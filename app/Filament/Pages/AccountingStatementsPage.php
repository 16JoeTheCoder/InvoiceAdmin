<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Models\Account;
use App\Models\JournalLine;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Support\Pdf;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingStatementsPage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasModuleToggle;
    use InteractsWithSchemas;

    protected static ?string $moduleKey = 'double_entry_gl';

    protected static ?string $modulePermission = 'reports.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::ACCOUNTING;

    protected static ?string $navigationLabel = 'Laporan Keuangan';

    protected static ?string $title = 'Laporan Keuangan';

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.accounting-statements-page';

    public const TYPES = [
        'trial_balance' => 'Neraca Saldo',
        'balance_sheet' => 'Neraca',
        'income_statement' => 'Laba Rugi',
        'cash_flow' => 'Arus Kas',
        'general_ledger' => 'Buku Besar',
    ];

    public ?array $data = [];

    public string $tab = 'trial_balance';

    public function mount(): void
    {
        $this->form->fill([
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->endOfMonth()->toDateString(),
            'account_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(3)->statePath('data')->components([
            DatePicker::make('from')->label('Dari')->native(false)->live()->required(),
            DatePicker::make('to')->label('Sampai')->native(false)->live()->required()->afterOrEqual('from'),
            Select::make('account_id')
                ->label('Akun (Buku Besar)')
                ->options(fn () => JournalEntryResource::accountOptions())
                ->searchable()
                ->live()
                ->afterStateUpdated(fn ($state) => $state ? $this->tab = 'general_ledger' : null),
        ]);
    }

    public function setTab(string $tab): void
    {
        if (array_key_exists($tab, self::TYPES)) {
            $this->tab = $tab;
        }
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function period(): array
    {
        $from = Carbon::parse($this->data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($this->data['to'] ?? now()->endOfMonth())->startOfDay();

        return [$from, $to->lt($from) ? $from->copy() : $to];
    }

    public function getReport(): array
    {
        [$from, $to] = $this->period();

        return static::report($this->tab, $from, $to, $this->data['account_id'] ?? null);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('xlsx')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('reports.export'))
                ->label('Export XLSX')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function (): StreamedResponse {
                    [$from, $to] = $this->period();
                    $report = static::report($this->tab, $from, $to, $this->data['account_id'] ?? null);
                    $path = static::xlsx($report);

                    return response()->streamDownload(function () use ($path) {
                        readfile($path);
                        @unlink($path);
                    }, static::filename($report, 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
                }),
            Action::make('pdf')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('reports.export'))
                ->label('Export PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (): StreamedResponse {
                    [$from, $to] = $this->period();
                    $report = static::report($this->tab, $from, $to, $this->data['account_id'] ?? null);
                    $bytes = static::renderPdf($report);

                    return response()->streamDownload(fn () => print ($bytes), static::filename($report, 'pdf'), ['Content-Type' => 'application/pdf']);
                }),
        ];
    }

    // ---------------------------------------------------------------- aggregation (public for V1 / exports)

    /**
     * Per-account opening (debit − credit before $from) and period debit/credit, in one grouped query.
     *
     * @return Collection<int, array{account: Account, opening: string, debit: string, credit: string, closing: string}>
     */
    public static function balances(Carbon $from, Carbon $to): Collection
    {
        $f = $from->toDateString();
        $sums = JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('e.entry_date', '<=', $to->toDateString())
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id,
                SUM(CASE WHEN e.entry_date < ? THEN journal_lines.debit - journal_lines.credit ELSE 0 END) AS opening,
                SUM(CASE WHEN e.entry_date >= ? THEN journal_lines.debit ELSE 0 END) AS period_debit,
                SUM(CASE WHEN e.entry_date >= ? THEN journal_lines.credit ELSE 0 END) AS period_credit', [$f, $f, $f])
            ->toBase()
            ->get()
            ->keyBy('account_id');

        return Account::query()->orderBy('code')->get()->mapWithKeys(function (Account $a) use ($sums) {
            $s = $sums->get($a->id);
            $opening = MoneyMath::round(self::dec($s?->opening));
            $debit = MoneyMath::round(self::dec($s?->period_debit));
            $credit = MoneyMath::round(self::dec($s?->period_credit));

            return [$a->id => [
                'account' => $a,
                'opening' => $opening,
                'debit' => $debit,
                'credit' => $credit,
                'closing' => MoneyMath::sub(MoneyMath::add($opening, $debit), $credit),
            ]];
        });
    }

    /**
     * @return array{rows: list<array{code: string, name: string, type: string, opening: string, debit: string, credit: string, closing_debit: string, closing_credit: string}>,
     *               totals: array{debit: string, credit: string, closing_debit: string, closing_credit: string}}
     */
    public static function trialBalance(Carbon $from, Carbon $to): array
    {
        $rows = [];
        foreach (static::balances($from, $to) as $b) {
            if (MoneyMath::isZero($b['opening']) && MoneyMath::isZero($b['debit']) && MoneyMath::isZero($b['credit'])) {
                continue;
            }
            $rows[] = [
                'code' => $b['account']->code,
                'name' => $b['account']->name,
                'type' => $b['account']->type,
                'opening' => $b['opening'],
                'debit' => $b['debit'],
                'credit' => $b['credit'],
                'closing_debit' => MoneyMath::gt($b['closing'], 0) ? $b['closing'] : '0.00',
                'closing_credit' => MoneyMath::lt($b['closing'], 0) ? MoneyMath::abs($b['closing']) : '0.00',
            ];
        }

        $col = fn (string $k) => MoneyMath::sum(array_column($rows, $k));

        return [
            'rows' => $rows,
            'totals' => ['debit' => $col('debit'), 'credit' => $col('credit'), 'closing_debit' => $col('closing_debit'), 'closing_credit' => $col('closing_credit')],
        ];
    }

    public static function statementPdf(string $type, Carbon $from, Carbon $to): string
    {
        return static::renderPdf(static::report($type, $from, $to));
    }

    /**
     * Uniform tabular report used by the page, XLSX and PDF.
     *
     * @return array{type: string, title: string, period: string, columns: list<string>, numericFrom: int,
     *               blocks: list<array{heading: ?string, rows: list<list<?string>>, total: ?list<?string>}>, grandTotal: ?list<?string>, note: ?string}
     */
    public static function report(string $type, Carbon $from, Carbon $to, int|string|null $accountId = null): array
    {
        $base = [
            'type' => $type,
            'title' => self::TYPES[$type] ?? $type,
            'period' => $type === 'balance_sheet'
                ? 'Per '.$to->translatedFormat('d F Y')
                : $from->translatedFormat('d M Y').' – '.$to->translatedFormat('d M Y'),
            'note' => null,
        ];

        return array_merge($base, match ($type) {
            'balance_sheet' => static::balanceSheetReport($from, $to),
            'income_statement' => static::incomeStatementReport($from, $to),
            'cash_flow' => static::cashFlowReport($from, $to),
            'general_ledger' => static::generalLedgerReport($from, $to, $accountId),
            default => static::trialBalanceReport($from, $to),
        });
    }

    protected static function trialBalanceReport(Carbon $from, Carbon $to): array
    {
        $tb = static::trialBalance($from, $to);

        return [
            'columns' => ['Kode', 'Akun', 'Saldo awal (D−K)', 'Debit', 'Kredit', 'Saldo akhir debit', 'Saldo akhir kredit'],
            'numericFrom' => 2,
            'blocks' => [[
                'heading' => null,
                'rows' => array_map(fn ($r) => [$r['code'], $r['name'], $r['opening'], $r['debit'], $r['credit'], $r['closing_debit'], $r['closing_credit']], $tb['rows']),
                'total' => null,
            ]],
            'grandTotal' => [null, 'Total', null, $tb['totals']['debit'], $tb['totals']['credit'], $tb['totals']['closing_debit'], $tb['totals']['closing_credit']],
        ];
    }

    protected static function balanceSheetReport(Carbon $from, Carbon $to): array
    {
        $balances = static::balances($from, $to);
        $section = function (string $type) use ($balances): array {
            $rows = [];
            foreach ($balances as $b) {
                if ($b['account']->type !== $type) {
                    continue;
                }
                $amount = AccountResource::normalBalance($type, $b['closing'], 0);
                if (! MoneyMath::isZero($amount)) {
                    $rows[] = [$b['account']->code, $b['account']->name, $amount];
                }
            }

            return $rows;
        };
        $profit = function (string $key) use ($balances): string {
            $total = '0.00';
            foreach ($balances as $b) {
                if (in_array($b['account']->type, ['revenue', 'expense'], true)) {
                    $total = MoneyMath::sub($total, $key === 'opening' ? $b['opening'] : MoneyMath::sub($b['debit'], $b['credit']));
                }
            }

            return $total;
        };

        $assets = $section('asset');
        $liabilities = $section('liability');
        $equity = $section('equity');
        $equity[] = [null, 'Laba ditahan belum ditutup (periode lalu)', $profit('opening')];
        $equity[] = [null, 'Laba periode berjalan', $profit('period')];

        $sum = fn (array $rows) => MoneyMath::sum(array_column($rows, 2));
        $totalAssets = $sum($assets);
        $totalLe = MoneyMath::add($sum($liabilities), $sum($equity));

        return [
            'columns' => ['Kode', 'Akun', 'Saldo'],
            'numericFrom' => 2,
            'blocks' => [
                ['heading' => 'Aset', 'rows' => $assets, 'total' => [null, 'Total Aset', $totalAssets]],
                ['heading' => 'Liabilitas', 'rows' => $liabilities, 'total' => [null, 'Total Liabilitas', $sum($liabilities)]],
                ['heading' => 'Ekuitas', 'rows' => $equity, 'total' => [null, 'Total Ekuitas', $sum($equity)]],
            ],
            'grandTotal' => [null, 'Total Liabilitas & Ekuitas', $totalLe],
            'note' => MoneyMath::eq($totalAssets, $totalLe) ? null : 'Selisih '.MoneyMath::idr(MoneyMath::sub($totalAssets, $totalLe), true),
        ];
    }

    protected static function incomeStatementReport(Carbon $from, Carbon $to): array
    {
        $groups = ['sales' => [], 'cogs' => [], 'operating' => [], 'other_income' => [], 'other_expense' => []];
        foreach (static::balances($from, $to) as $b) {
            $a = $b['account'];
            if (! in_array($a->type, ['revenue', 'expense'], true)) {
                continue;
            }
            $amount = AccountResource::normalBalance($a->type, $b['debit'], $b['credit']);
            if (MoneyMath::isZero($amount)) {
                continue;
            }
            $key = $a->type === 'revenue'
                ? ($a->subtype === 'other_income' ? 'other_income' : 'sales')
                : (in_array($a->subtype, ['cogs', 'other_expense'], true) ? $a->subtype : 'operating');
            $groups[$key][] = [$a->code, $a->name, $amount];
        }
        $sum = fn (string $k) => MoneyMath::sum(array_column($groups[$k], 2));
        $gross = MoneyMath::sub($sum('sales'), $sum('cogs'));
        $operating = MoneyMath::sub($gross, $sum('operating'));
        $net = MoneyMath::sub(MoneyMath::add($operating, $sum('other_income')), $sum('other_expense'));

        return [
            'columns' => ['Kode', 'Akun', 'Jumlah'],
            'numericFrom' => 2,
            'blocks' => [
                ['heading' => 'Pendapatan usaha', 'rows' => $groups['sales'], 'total' => [null, 'Pendapatan bersih', $sum('sales')]],
                ['heading' => 'Harga pokok penjualan', 'rows' => $groups['cogs'], 'total' => [null, 'Laba kotor', $gross]],
                ['heading' => 'Beban operasional', 'rows' => $groups['operating'], 'total' => [null, 'Laba usaha', $operating]],
                ['heading' => 'Pendapatan & beban lain', 'rows' => [
                    ...$groups['other_income'],
                    ...array_map(fn ($r) => [$r[0], $r[1], MoneyMath::neg($r[2])], $groups['other_expense']),
                ], 'total' => null],
            ],
            'grandTotal' => [null, 'Laba (rugi) bersih', $net],
        ];
    }

    protected static function cashFlowReport(Carbon $from, Carbon $to): array
    {
        $cashIds = Account::query()->whereIn('subtype', ['cash', 'bank'])->pluck('id');
        $entryIds = JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $cashIds)
            ->whereDate('e.entry_date', '>=', $from->toDateString())
            ->whereDate('e.entry_date', '<=', $to->toDateString())
            ->distinct()
            ->pluck('journal_lines.journal_entry_id');

        $flows = [];
        JournalLine::query()
            ->with('account')
            ->whereIn('journal_entry_id', $entryIds)
            ->whereNotIn('account_id', $cashIds)
            ->get()
            ->each(function (JournalLine $l) use (&$flows) {
                $a = $l->account;
                $flows[$a->id] ??= ['account' => $a, 'amount' => '0.00'];
                $flows[$a->id]['amount'] = MoneyMath::add($flows[$a->id]['amount'], MoneyMath::sub($l->credit, $l->debit));
            });

        $sections = ['operating' => [], 'investing' => [], 'financing' => []];
        foreach (collect($flows)->sortBy(fn ($f) => $f['account']->code) as $f) {
            if (MoneyMath::isZero($f['amount'])) {
                continue;
            }
            $a = $f['account'];
            $key = match (true) {
                $a->type === 'equity', $a->subtype === 'loan' => 'financing',
                $a->subtype === 'fixed_asset' => 'investing',
                default => 'operating',
            };
            $sections[$key][] = [$a->code, $a->name, $f['amount']];
        }
        $sum = fn (string $k) => MoneyMath::sum(array_column($sections[$k], 2));
        $net = MoneyMath::add($sum('operating'), $sum('investing'), $sum('financing'));

        $opening = MoneyMath::round(self::dec(JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $cashIds)
            ->whereDate('e.entry_date', '<', $from->toDateString())
            ->toBase()
            ->selectRaw('SUM(journal_lines.debit - journal_lines.credit) AS bal')
            ->value('bal')));

        return [
            'columns' => ['Kode', 'Akun lawan', 'Jumlah'],
            'numericFrom' => 2,
            'blocks' => [
                ['heading' => 'Aktivitas operasi', 'rows' => $sections['operating'], 'total' => [null, 'Kas bersih dari aktivitas operasi', $sum('operating')]],
                ['heading' => 'Aktivitas investasi', 'rows' => $sections['investing'], 'total' => [null, 'Kas bersih dari aktivitas investasi', $sum('investing')]],
                ['heading' => 'Aktivitas pendanaan', 'rows' => $sections['financing'], 'total' => [null, 'Kas bersih dari aktivitas pendanaan', $sum('financing')]],
                ['heading' => null, 'rows' => [
                    [null, 'Kenaikan (penurunan) kas', $net],
                    [null, 'Saldo kas & bank awal', $opening],
                ], 'total' => null],
            ],
            'grandTotal' => [null, 'Saldo kas & bank akhir', MoneyMath::add($opening, $net)],
        ];
    }

    protected static function generalLedgerReport(Carbon $from, Carbon $to, int|string|null $accountId): array
    {
        $account = $accountId ? Account::query()->find($accountId) : null;
        $columns = ['Tanggal', 'No. Jurnal', 'Keterangan', 'Debit', 'Kredit', 'Saldo'];
        if (! $account) {
            return ['columns' => $columns, 'numericFrom' => 3, 'blocks' => [], 'grandTotal' => null, 'note' => 'Pilih akun untuk melihat buku besar.'];
        }

        $lines = JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->whereDate('e.entry_date', '<=', $to->toDateString())
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('journal_lines.id')
            ->get(['journal_lines.debit', 'journal_lines.credit', 'journal_lines.memo', 'e.entry_date', 'e.number', 'e.description']);

        $f = $from->toDateString();
        $opening = '0.00';
        $rows = [];
        foreach ($lines as $l) {
            $delta = AccountResource::normalBalance($account->type, $l->debit, $l->credit);
            if (Carbon::parse($l->entry_date)->toDateString() < $f) {
                $opening = MoneyMath::add($opening, $delta);

                continue;
            }
            $rows[] = [Carbon::parse($l->entry_date)->format('d/m/Y'), $l->number, $l->memo ?: $l->description, MoneyMath::round($l->debit), MoneyMath::round($l->credit), $delta];
        }
        $running = $opening;
        foreach ($rows as &$r) {
            $running = MoneyMath::add($running, $r[5]);
            $r[5] = $running;
        }
        unset($r);

        return [
            'title' => "Buku Besar · {$account->code} {$account->name}",
            'columns' => $columns,
            'numericFrom' => 3,
            'blocks' => [[
                'heading' => null,
                'rows' => [[null, null, 'Saldo awal', null, null, $opening], ...$rows],
                'total' => null,
            ]],
            'grandTotal' => [null, null, 'Saldo akhir', MoneyMath::sum(array_column($rows, 3)), MoneyMath::sum(array_column($rows, 4)), $running],
        ];
    }

    // ---------------------------------------------------------------- exports

    public static function renderPdf(array $report): string
    {
        return Pdf::render('pdf.financial-statement', ['report' => $report], count($report['columns']) > 4 ? 'landscape' : 'portrait');
    }

    /** Writes the report to a temp XLSX and returns its path. */
    public static function xlsx(array $report): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kairos-fs-').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues([$report['title']]));
        $writer->addRow(Row::fromValues([$report['period']]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues($report['columns']));
        foreach ($report['blocks'] as $block) {
            if ($block['heading']) {
                $writer->addRow(Row::fromValues([$block['heading']]));
            }
            foreach ($block['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
            }
            if ($block['total']) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $block['total'])));
            }
        }
        if ($report['grandTotal']) {
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $report['grandTotal'])));
        }
        $writer->close();

        return $path;
    }

    protected static function filename(array $report, string $ext): string
    {
        return trim(preg_replace('/[^A-Za-z0-9]+/', '-', $report['title'].' '.$report['period']), '-').'.'.$ext;
    }

    /** DB SUM() may come back as int/float (SQLite) or decimal string (MySQL); normalise to a decimal string. */
    protected static function dec(mixed $value): string
    {
        return $value === null ? '0' : (string) $value;
    }
}
