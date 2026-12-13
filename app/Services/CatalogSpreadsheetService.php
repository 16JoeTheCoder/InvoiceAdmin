<?php

namespace App\Services;

use App\Contracts\StockLedgerInterface;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Support\MoneyMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class CatalogSpreadsheetService
{
    public const COLUMNS = ['sku', 'name', 'brand', 'tire_size', 'load_speed_index', 'sell_price_b2b', 'sell_price_b2c', 'min_stock_alert', 'warehouse_code', 'qty'];

    public function __construct(private StockLedgerInterface $ledger) {}

    /** Writes one row per product × warehouse stock level (a product with no stock gets one blank-warehouse row). Returns the file path. */
    public function export(string $format = 'xlsx'): string
    {
        $path = sys_get_temp_dir().'/kairos-catalog-'.now()->format('Ymd-His').'-'.Str::random(6).'.'.$format;
        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::COLUMNS));

        Product::query()->with('stockLevels.warehouse')->orderBy('sku')->chunk(500, function ($products) use ($writer) {
            foreach ($products as $product) {
                $base = [
                    $product->sku, $product->name, $product->brand, $product->tire_size, $product->load_speed_index,
                    MoneyMath::plain($product->sell_price_b2b), MoneyMath::plain($product->sell_price_b2c), $product->min_stock_alert,
                ];
                $levels = $product->stockLevels->isEmpty() ? [null] : $product->stockLevels->all();
                foreach ($levels as $level) {
                    $writer->addRow(Row::fromValues([...$base, $level?->warehouse->code ?? '', $level?->qty_on_hand ?? 0]));
                }
            }
        });
        $writer->close();

        return $path;
    }

    /**
     * Upserts products by SKU and moves stock to the sheet's qty via adjustment movements.
     *
     * @return array{created: int, updated: int, adjusted: int, errors: list<string>}
     */
    public function import(string $path, ?string $format = null): array
    {
        $format ??= strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $reader = $format === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        $summary = ['created' => 0, 'updated' => 0, 'adjusted' => 0, 'errors' => []];
        $warehouses = Warehouse::query()->pluck('id', 'code');
        $header = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $index => $row) {
                $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower((string) $h), $values);

                    continue;
                }
                if (array_filter($values, fn ($v) => $v !== '' && $v !== null) === []) {
                    continue;
                }
                $data = array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), null));
                try {
                    $this->importRow($data, $warehouses->all(), $summary);
                } catch (\Throwable $e) {
                    $summary['errors'][] = "Row {$index}: {$e->getMessage()}";
                }
            }
            break;
        }
        $reader->close();

        return $summary;
    }

    /** @param array<string, int> $warehouses code => id */
    private function importRow(array $data, array $warehouses, array &$summary): void
    {
        $sku = (string) ($data['sku'] ?? '');
        if ($sku === '') {
            throw new \InvalidArgumentException('SKU is empty.');
        }
        $code = (string) ($data['warehouse_code'] ?? '');
        if ($code !== '' && ! isset($warehouses[$code])) {
            throw new \InvalidArgumentException("Unknown warehouse code {$code} — create it first or fix the sheet.");
        }

        DB::transaction(function () use ($data, $sku, $code, $warehouses, &$summary) {
            $attributes = array_filter([
                'name' => $data['name'] ?? null,
                'brand' => $data['brand'] ?? null,
                'tire_size' => $data['tire_size'] ?? null,
                'load_speed_index' => $data['load_speed_index'] ?? null,
                'sell_price_b2b' => $this->money($data['sell_price_b2b'] ?? null),
                'sell_price_b2c' => $this->money($data['sell_price_b2c'] ?? null),
                'min_stock_alert' => $this->int($data['min_stock_alert'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');

            $product = Product::query()->where('sku', $sku)->first();
            if ($product === null) {
                $product = Product::query()->create(['sku' => $sku, 'name' => $attributes['name'] ?? $sku, ...$attributes]);
                $summary['created']++;
            } else {
                $product->update($attributes);
                $summary['updated']++;
            }

            $target = $this->int($data['qty'] ?? null);
            if ($code === '' || $target === null) {
                return;
            }
            if ($target < 0) {
                throw new \InvalidArgumentException("Qty for {$sku} cannot be negative.");
            }
            $current = (int) StockLevel::query()->where(['product_id' => $product->id, 'warehouse_id' => $warehouses[$code]])->value('qty_on_hand');
            if ($target !== $current) {
                $this->ledger->adjustStock($product, $warehouses[$code], $target - $current, 'adjustment', 'Catalog import');
                $summary['adjusted']++;
            }
        });
    }

    private function money(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : MoneyMath::round((string) $value);
    }

    private function int(mixed $value): ?int
    {
        return $value === null || $value === '' || ! is_numeric($value) ? null : (int) $value;
    }
}
