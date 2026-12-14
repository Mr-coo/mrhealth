<?php

namespace App\Http\Controllers\Accounting;

use App\Accounting\Reports\LedgerReports;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

/** Print-friendly page of the report the user was looking at; filters arrive as query parameters. */
class PrintReport extends Controller
{
    public function __invoke(Request $request, LedgerReports $reports, string $report)
    {
        $asOf = $this->date($request->query('as_of'), today());
        $from = $this->date($request->query('from'), today()->startOfMonth());
        $to = $this->date($request->query('to'), today());

        [$title, $period, $data] = match ($report) {
            'trial-balance' => ['Neraca saldo', 'Per '.$asOf->translatedFormat('j F Y'), $reports->trialBalance($asOf)],
            'balance-sheet' => ['Neraca', 'Per '.$asOf->translatedFormat('j F Y'), $reports->balanceSheet($asOf)],
            'income-statement' => ['Laba rugi', $from->translatedFormat('j F Y').' sampai '.$to->translatedFormat('j F Y'), $reports->incomeStatement($from, $to)],
            'ledger' => $this->ledger($request, $reports, $from, $to),
        };

        return view('print.report', [
            'kind' => $report,
            'title' => $title,
            'period' => $period,
            'report' => $data,
            'clinic' => Setting::get('clinic_name', 'MrHealth'),
            'back' => route(['trial-balance' => 'accounting.trial-balance', 'balance-sheet' => 'accounting.balance-sheet', 'income-statement' => 'accounting.income-statement', 'ledger' => 'accounting.ledger'][$report], $request->query()),
        ]);
    }

    private function ledger(Request $request, LedgerReports $reports, Carbon $from, Carbon $to): array
    {
        $account = Account::where('code', (string) $request->query('account'))->firstOrFail();

        return ['Buku besar: '.$account->code.' '.$account->name, $from->translatedFormat('j F Y').' sampai '.$to->translatedFormat('j F Y'), $reports->generalLedger($account->code, $from, $to)];
    }

    private function date(mixed $value, Carbon $fallback): Carbon
    {
        try {
            return is_string($value) ? (Carbon::createFromFormat('!Y-m-d', $value) ?: $fallback) : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }
}
