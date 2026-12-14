<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\Invoice;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Continuous invoice numbering set in Company settings.
 *
 * Pattern tokens: {YYYY} {YY} {MM} {M} {MR} (Roman month, VI) {DD}, plus one counter:
 * {N} (no padding) or a run of zeros like {0000} (padded). Kairos default: {MR}-T-{N} → VI-T-1127.
 * The counter (invoice_next_number) never resets unless invoice_number_reset is 'yearly' or 'monthly'.
 * Saving any invoice whose number fits the pattern moves the counter past it, so a typed number "teaches" the sequence.
 */
final class InvoiceNumber
{
    public const DEFAULT_PATTERN = '{MR}-T-{N}';

    public const RESETS = ['never' => 'Never (continuous)', 'yearly' => 'Every January', 'monthly' => 'Every month'];

    private const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function pattern(): string
    {
        return CompanySetting::current()->invoice_number_pattern ?: self::DEFAULT_PATTERN;
    }

    public static function isValidPattern(string $pattern): bool
    {
        return preg_match_all('/\{(N|0+)\}/', $pattern) === 1;
    }

    public static function render(string $pattern, CarbonInterface $date, int $seq): string
    {
        $out = self::dateTokens($pattern, $date);

        return preg_replace_callback('/\{(N|0+)\}/', fn ($m) => $m[1] === 'N' ? (string) $seq : str_pad((string) $seq, strlen($m[1]), '0', STR_PAD_LEFT), $out, 1);
    }

    /** Sequence number inside $number when it fits the pattern for $date, else null. */
    public static function parse(string $number, CarbonInterface $date, ?string $pattern = null): ?int
    {
        $rendered = self::dateTokens($pattern ?? self::pattern(), $date);
        $parts = preg_split('/\{(?:N|0+)\}/', $rendered, 2);
        if (count($parts) !== 2) {
            return null;
        }
        $regex = '/^'.preg_quote($parts[0], '/').'(\d+)'.preg_quote($parts[1], '/').'$/i';

        return preg_match($regex, trim($number), $m) ? (int) $m[1] : null;
    }

    public static function period(CarbonInterface $date, ?string $reset = null): string
    {
        return match ($reset ?? CompanySetting::current()->invoice_number_reset) {
            'yearly' => $date->format('Y'),
            'monthly' => $date->format('Y-m'),
            default => '',
        };
    }

    /** The next free number for $date, without using it up. */
    public static function preview(?CarbonInterface $date = null): string
    {
        $date ??= today();
        $s = CompanySetting::current();
        $pattern = self::pattern();
        $period = self::period($date, $s->invoice_number_reset);

        if ($period === (string) $s->invoice_number_period || $s->invoice_number_reset === 'never') {
            $seq = max(1, (int) $s->invoice_next_number);
        } else {
            // A period the counter has not reached (new month/year) starts at 1; an older one continues after its highest number.
            $seq = 1 + Invoice::query()->pluck('invoice_number')
                ->map(fn (string $n) => self::parse($n, $date, $pattern))->filter()->max();
        }

        for ($i = 0; $i < 1000; $i++, $seq++) {
            $candidate = self::render($pattern, $date, $seq);
            if (! Invoice::query()->where('invoice_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $candidate;
    }

    /** Moves the counter past a saved number (atomic, so concurrent saves can't move it backwards). */
    public static function advance(string $number, CarbonInterface $date): void
    {
        $s = CompanySetting::current();
        $seq = self::parse($number, $date);
        if ($seq === null) {
            return;
        }
        $period = self::period($date, $s->invoice_number_reset);
        $stored = (string) $s->invoice_number_period;

        if ($s->invoice_number_reset !== 'never' && $period < $stored) {
            return; // back-dated into an earlier period: leave the current counter alone
        }
        $query = CompanySetting::query()->whereKey($s->getKey());
        if ($s->invoice_number_reset === 'never' || $period === $stored) {
            $query->where('invoice_next_number', '<=', $seq);
        }
        $query->update(['invoice_next_number' => $seq + 1, 'invoice_number_period' => $period]);
    }

    /**
     * Runs $create with a number; if another save took that number first (unique index), retries with the next free one.
     *
     * @template T
     * @param  Closure(string): T  $create
     * @return T
     */
    public static function claim(?string $requested, CarbonInterface $date, Closure $create): mixed
    {
        $number = filled($requested) ? trim($requested) : self::preview($date);
        for ($try = 1; ; $try++) {
            try {
                return $create($number);
            } catch (UniqueConstraintViolationException $e) {
                if ($try >= 5) {
                    throw $e;
                }
                $number = self::preview($date);
            }
        }
    }

    /** Soft warnings for a number the user typed: gaps and out-of-order dates. Duplicates are blocked by validation. */
    public static function warnings(?string $number, mixed $date, ?int $ignoreId = null): array
    {
        if (blank($number) || blank($date)) {
            return [];
        }
        $date = Carbon::parse($date);
        $warnings = [];
        $seq = self::parse($number, $date);
        $expected = (int) self::parse(self::preview($date), $date);

        if ($seq === null) {
            $warnings[] = __('Doesn\'t follow the numbering pattern :p, so the counter won\'t follow it.', ['p' => self::pattern()]);
        } elseif ($seq > $expected && ! $ignoreId) {
            $warnings[] = $seq - $expected === 1
                ? __('Skips number :n.', ['n' => $expected])
                : __('Skips :count numbers (:from to :to).', ['count' => $seq - $expected, 'from' => $expected, 'to' => $seq - 1]);
        }

        $later = Invoice::query()->whereDate('issue_date', '>', $date)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->orderBy('issue_date')->first(['invoice_number', 'issue_date']);
        if ($later && $seq !== null && ($laterSeq = self::parse($later->invoice_number, $later->issue_date)) !== null && $laterSeq < $seq) {
            $warnings[] = __('Invoice :n has a lower number but a later date.', ['n' => $later->invoice_number]);
        }

        return $warnings;
    }

    private static function dateTokens(string $pattern, CarbonInterface $date): string
    {
        return strtr($pattern, [
            '{YYYY}' => $date->format('Y'),
            '{YY}' => $date->format('y'),
            '{MM}' => $date->format('m'),
            '{MR}' => self::ROMAN[$date->month - 1],
            '{M}' => (string) $date->month,
            '{DD}' => $date->format('d'),
        ]);
    }
}
