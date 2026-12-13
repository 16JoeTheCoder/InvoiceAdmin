<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\BankMutation;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\MoneyMath;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** KlikBCA "Mutasi Rekening" CSV import and invoice matching. */
class BcaMutationService
{
    /** Tokens too generic to identify a customer inside a bank description. */
    private const STOP_WORDS = ['PT', 'CV', 'UD', 'PD', 'TBK', 'TOKO', 'BAN', 'THE', 'DAN', 'AND', 'INDONESIA', 'JAYA', 'SUKSES', 'ABADI'];

    public function __construct(protected InvoiceService $invoices) {}

    /** @return array{created: int, skipped: int} */
    public function import(string $csvContents): array
    {
        $lines = preg_split('/\r\n|\r|\n/', ltrim($csvContents, "\xEF\xBB\xBF"));
        [$periodStart, $periodEnd] = $this->period($lines);
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($lines, $periodStart, $periodEnd, &$created, &$skipped) {
            foreach ($lines as $line) {
                $row = $this->parseRow($line, $periodStart, $periodEnd);
                if ($row === null) {
                    continue;
                }
                if ($row['direction'] !== 'CR' || BankMutation::query()->where('row_hash', $row['row_hash'])->exists()) {
                    $skipped++;

                    continue;
                }
                BankMutation::query()->create($row + ['status' => 'unmatched']);
                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** Open invoices ranked: exact balance match first, then customer name tokens found in the description. */
    public function suggestMatches(BankMutation $mutation): Collection
    {
        $description = Str::upper($mutation->description);

        return Invoice::query()
            ->with('customer')
            ->whereIn('status', array_map(fn (InvoiceStatus $s) => $s->value, InvoiceStatus::open()))
            ->orderBy('due_date')
            ->get()
            ->map(function (Invoice $invoice) use ($mutation, $description) {
                $score = (MoneyMath::eq($invoice->balanceDue(), $mutation->amount) ? 2 : 0)
                    + ($this->nameMatches($invoice->customer->name, $description) ? 1 : 0);

                return ['invoice' => $invoice, 'score' => $score];
            })
            ->filter(fn (array $m) => $m['score'] > 0)
            ->sortByDesc('score')
            ->pluck('invoice')
            ->values();
    }

    public function reconcile(BankMutation $mutation, Invoice $invoice): Payment
    {
        if ($mutation->status !== 'unmatched' || $mutation->direction !== 'CR') {
            throw new DomainException('This bank mutation is already reconciled or is not an incoming transfer.');
        }

        return DB::transaction(function () use ($mutation, $invoice) {
            $payment = $this->invoices->recordPayment(
                $invoice,
                (string) $mutation->amount,
                $mutation->txn_date->toDateString(),
                'bank_transfer',
                Str::limit($mutation->description, 250, ''),
            );
            $mutation->update(['payment_id' => $payment->id, 'status' => 'matched']);

            return $payment;
        });
    }

    /** @param list<string> $lines @return array{0: ?Carbon, 1: ?Carbon} */
    private function period(array $lines): array
    {
        foreach (array_slice($lines, 0, 12) as $line) {
            if (preg_match('#(\d{2}/\d{2}/\d{4})\s*-\s*(\d{2}/\d{2}/\d{4})#', $line, $m)) {
                return [Carbon::createFromFormat('d/m/Y', $m[1])->startOfDay(), Carbon::createFromFormat('d/m/Y', $m[2])->startOfDay()];
            }
        }

        return [null, null];
    }

    /** @return array{txn_date: string, description: string, branch: ?string, amount: string, direction: string, balance: ?string, row_hash: string}|null */
    private function parseRow(string $line, ?Carbon $periodStart, ?Carbon $periodEnd): ?array
    {
        if (trim($line) === '') {
            return null;
        }
        $cols = array_map('trim', str_getcsv($line, ',', '"', ''));
        if (count($cols) < 4 || ! preg_match('#^\'?(\d{2})/(\d{2})(?:/(\d{4}))?$#', $cols[0], $d)) {
            return null;
        }

        if (! preg_match('/^([\d,]+(?:\.\d{1,2})?)\s*(CR|DB)?$/i', $cols[3], $a)) {
            return null;
        }
        $direction = strtoupper($a[2] ?? '') ?: strtoupper($cols[4] ?? '');
        if (! in_array($direction, ['CR', 'DB'], true)) {
            return null;
        }

        $date = $this->date((int) $d[1], (int) $d[2], isset($d[3]) ? (int) $d[3] : null, $periodStart, $periodEnd);
        $amount = MoneyMath::round(str_replace(',', '', $a[1]));
        $balanceRaw = str_replace(',', '', $cols[5] ?? '');
        $balance = is_numeric($balanceRaw) ? MoneyMath::round($balanceRaw) : null;
        $branch = ($cols[2] ?? '') !== '' ? $cols[2] : null;
        $description = Str::limit(Str::squish($cols[1]), 255, '');

        return [
            'txn_date' => $date->toDateString(),
            'description' => $description,
            'branch' => $branch,
            'amount' => $amount,
            'direction' => $direction,
            'balance' => $balance,
            'row_hash' => hash('sha256', implode('|', [$date->toDateString(), $description, $branch, $amount, $direction, $balance])),
        ];
    }

    private function date(int $day, int $month, ?int $year, ?Carbon $periodStart, ?Carbon $periodEnd): Carbon
    {
        if ($year !== null) {
            return Carbon::create($year, $month, $day)->startOfDay();
        }
        if ($periodStart === null) {
            return Carbon::create(today()->year, $month, $day)->startOfDay();
        }
        $date = Carbon::create($periodStart->year, $month, $day)->startOfDay();

        return $date->lt($periodStart) && $periodEnd !== null ? $date->setYear($periodEnd->year) : $date;
    }

    private function nameMatches(string $customerName, string $description): bool
    {
        foreach (preg_split('/[^A-Z0-9]+/', Str::upper($customerName), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if (strlen($token) >= 3 && ! in_array($token, self::STOP_WORDS, true) && str_contains($description, $token)) {
                return true;
            }
        }

        return false;
    }
}
