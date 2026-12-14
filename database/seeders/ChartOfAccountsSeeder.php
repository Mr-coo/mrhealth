<?php

namespace Database\Seeders;

use App\Accounting\AccountCodes as C;
use App\Enums\AccountType as T;
use App\Models\Account;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            [C::KAS, 'Kas', T::Asset],
            [C::BANK, 'Bank', T::Asset],
            [C::PIUTANG_BPJS, 'Piutang BPJS Kesehatan', T::Asset],
            [C::PERSEDIAAN_OBAT, 'Persediaan Obat', T::Asset],
            [C::HUTANG_USAHA, 'Hutang Usaha', T::Liability],
            [C::MODAL, 'Modal', T::Equity],
            [C::LABA_DITAHAN, 'Laba Ditahan', T::Equity],
            [C::PENDAPATAN_JASA, 'Pendapatan Jasa Medis', T::Revenue],
            [C::PENDAPATAN_OBAT, 'Pendapatan Obat', T::Revenue],
            [C::PENDAPATAN_ADMIN, 'Pendapatan Administrasi', T::Revenue],
            [C::HPP_OBAT, 'Harga Pokok Obat', T::Expense],
            [C::BEBAN_OPERASIONAL, 'Beban Operasional', T::Expense],
            [C::SELISIH_KLAIM_BPJS, 'Selisih Klaim BPJS', T::Expense],
        ];

        foreach ($accounts as [$code, $name, $type]) {
            Account::updateOrCreate(['code' => $code], ['name' => $name, 'type' => $type, 'is_active' => true]);
        }
    }
}
