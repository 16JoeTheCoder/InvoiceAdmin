<?php

namespace App\Filament\Pages;

use App\Enums\InvoiceStatus;
use App\Models\CreditNote;
use App\Models\InputVatRecord;
use App\Models\Invoice;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Support\Pdf;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

class TaxSummaryPage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasModuleToggle;
    use InteractsWithSchemas;

    protected static ?string $moduleKey = 'ppn_netting';

    protected static ?string $modulePermission = 'coretax.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::TAX;

    protected static ?string $navigationLabel = 'Rekonsiliasi PPN';

    protected static ?string $title = 'Rekonsiliasi SPT Masa PPN';

    protected static ?int $navigationSort = 25;

    protected string $view = 'filament.pages.tax-summary-page';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['period' => now()->format('Y-m')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('period')
                    ->label('Masa pajak')
                    ->options(self::periodOptions())
                    ->required()
                    ->selectablePlaceholder(false)
                    ->live(),
            ])
            ->statePath('data');
    }

    public function getSummary(): array
    {
        return static::summary($this->data['period'] ?? now()->format('Y-m'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('coretax.export'))
                ->label('Download PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function () {
                    $summary = $this->getSummary();

                    return Pdf::download('pdf.tax-summary', ['summary' => $summary], "Rekonsiliasi-PPN-{$summary['period']}.pdf");
                }),
        ];
    }

    /**
     * @return array{period: string, label: string, output_vat: string, credit_note_vat: string, ppn_keluaran: string,
     *     ppn_masukan: string, non_creditable_vat: string, net: string, position: string, invoice_count: int, input_count: int,
     *     breakdown: list<array{trx_code: string, count: int, dpp: string, other_tax_base: string, vat_amount: string, credit_note_vat: string, net_vat: string}>}
     */
    public static function summary(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfMonth();
        $range = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];

        $invoices = Invoice::query()
            ->whereNotNull('finalized_at')
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->whereBetween('issue_date', $range)
            ->get(['id', 'trx_code', 'dpp_tax_base', 'other_tax_base', 'vat_amount']);

        $creditNotes = CreditNote::query()
            ->where('status', 'posted')
            ->whereBetween('issue_date', $range)
            ->with('invoice:id,trx_code')
            ->get(['id', 'invoice_id', 'vat_amount']);

        $inputs = InputVatRecord::query()->where('period', $period)->get(['vat_amount', 'is_creditable']);

        $codeOf = fn ($model) => $model?->trx_code?->value ?? (string) $model?->trx_code;
        $codes = $invoices->map($codeOf)->merge($creditNotes->map(fn (CreditNote $cn) => $codeOf($cn->invoice)))
            ->filter()->unique()->sort()->values();

        $breakdown = $codes->map(function (string $code) use ($invoices, $creditNotes, $codeOf) {
            $rows = $invoices->filter(fn (Invoice $i) => $codeOf($i) === $code);
            $vat = MoneyMath::sum($rows->pluck('vat_amount'));
            $cnVat = MoneyMath::sum($creditNotes->filter(fn (CreditNote $cn) => $codeOf($cn->invoice) === $code)->pluck('vat_amount'));

            return [
                'trx_code' => $code,
                'count' => $rows->count(),
                'dpp' => MoneyMath::sum($rows->pluck('dpp_tax_base')),
                'other_tax_base' => MoneyMath::sum($rows->pluck('other_tax_base')),
                'vat_amount' => $vat,
                'credit_note_vat' => $cnVat,
                'net_vat' => MoneyMath::sub($vat, $cnVat),
            ];
        })->all();

        $output = MoneyMath::sum($invoices->pluck('vat_amount'));
        $cnTotal = MoneyMath::sum($creditNotes->pluck('vat_amount'));
        $keluaran = MoneyMath::sub($output, $cnTotal);
        $masukan = MoneyMath::sum($inputs->where('is_creditable', true)->pluck('vat_amount'));
        $net = MoneyMath::sub($keluaran, $masukan);

        return [
            'period' => $period,
            'label' => $start->translatedFormat('F Y'),
            'output_vat' => $output,
            'credit_note_vat' => $cnTotal,
            'ppn_keluaran' => $keluaran,
            'ppn_masukan' => $masukan,
            'non_creditable_vat' => MoneyMath::sum($inputs->where('is_creditable', false)->pluck('vat_amount')),
            'net' => $net,
            'position' => match (MoneyMath::compare($net, 0)) {
                1 => 'Kurang Bayar',
                -1 => 'Lebih Bayar',
                default => 'Nihil',
            },
            'invoice_count' => $invoices->count(),
            'input_count' => $inputs->count(),
            'breakdown' => $breakdown,
        ];
    }

    /** @return array<string, string> */
    public static function periodOptions(): array
    {
        return collect(range(0, 23))->mapWithKeys(function (int $i) {
            $month = now()->startOfMonth()->subMonths($i);

            return [$month->format('Y-m') => $month->translatedFormat('F Y')];
        })->all();
    }
}
