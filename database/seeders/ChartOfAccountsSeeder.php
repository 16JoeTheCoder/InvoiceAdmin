<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

/** SAK-EMKM style chart. Codes are stable: JournalEngineService resolves accounts by these codes. */
class ChartOfAccountsSeeder extends Seeder
{
    public const KAS = '1-1100';

    public const BANK_BCA = '1-1200';

    public const PIUTANG = '1-1300';

    public const PERSEDIAAN = '1-1400';

    public const PPN_MASUKAN = '1-1500';

    public const PPH23_PREPAID = '1-1510';

    public const PPH22_PREPAID = '1-1600';

    public const UTANG_USAHA = '2-1100';

    public const PPN_KELUARAN = '2-1200';

    public const UTANG_PPH23 = '2-1300';

    public const UTANG_PPH4_2 = '2-1310';

    public const BIAYA_IMPOR_YMH = '2-1400';

    public const MODAL = '3-1000';

    public const LABA_DITAHAN = '3-2000';

    public const PENJUALAN = '4-1000';

    public const RETUR_PENJUALAN = '4-1100';

    public const HPP = '5-1000';

    public const BEBAN_LAIN_LAIN = '6-1900';

    public const PENDAPATAN_LAIN = '8-1000';

    public const BEBAN_LAIN = '9-1000';

    /** code => [name, type, subtype] */
    public const ACCOUNTS = [
        '1-1100' => ['Kas', 'asset', 'cash'],
        '1-1200' => ['Bank BCA', 'asset', 'bank'],
        '1-1300' => ['Piutang Usaha', 'asset', 'receivable'],
        '1-1400' => ['Persediaan Barang Dagang', 'asset', 'inventory'],
        '1-1500' => ['PPN Masukan', 'asset', 'tax'],
        '1-1510' => ['PPh 23 Dibayar Dimuka', 'asset', 'tax'],
        '1-1600' => ['Uang Muka Pajak PPh 22 Impor', 'asset', 'tax'],
        '2-1100' => ['Utang Usaha', 'liability', 'payable'],
        '2-1200' => ['PPN Keluaran', 'liability', 'tax'],
        '2-1300' => ['Utang PPh 23', 'liability', 'tax'],
        '2-1310' => ['Utang PPh 4(2)', 'liability', 'tax'],
        '2-1400' => ['Biaya Impor Yang Masih Harus Dibayar', 'liability', 'accrued'],
        '3-1000' => ['Modal Disetor', 'equity', 'capital'],
        '3-2000' => ['Laba Ditahan', 'equity', 'retained_earnings'],
        '4-1000' => ['Penjualan', 'revenue', 'sales'],
        '4-1100' => ['Retur Penjualan', 'revenue', 'contra_revenue'],
        '5-1000' => ['Harga Pokok Penjualan', 'expense', 'cogs'],
        '6-1100' => ['Beban Gaji', 'expense', 'operating'],
        '6-1200' => ['Beban Sewa', 'expense', 'operating'],
        '6-1300' => ['Beban Listrik & Air', 'expense', 'operating'],
        '6-1400' => ['Beban Transportasi', 'expense', 'operating'],
        '6-1500' => ['Beban Jasa Profesional', 'expense', 'operating'],
        '6-1900' => ['Beban Lain-lain', 'expense', 'operating'],
        '8-1000' => ['Pendapatan Lain', 'revenue', 'other_income'],
        '9-1000' => ['Beban Lain', 'expense', 'other_expense'],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as $code => [$name, $type, $subtype]) {
            Account::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'type' => $type, 'subtype' => $subtype, 'is_system' => true, 'active' => true],
            );
        }
    }
}
