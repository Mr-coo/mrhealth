<?php

namespace App\Livewire\Accounting;

use App\Accounting\JournalPoster;
use App\Livewire\Concerns\ParsesReportDates;
use App\Livewire\Concerns\RunsActions;
use App\Models\Account;
use App\Models\ClosedPeriod;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Jurnal manual')]
class JournalForm extends Component
{
    use ParsesReportDates;
    use RunsActions;

    public string $date = '';

    public string $description = '';

    /** @var array<int, array{account: string, debit: string, credit: string, memo: string}> */
    public array $lines = [];

    public function mount(): void
    {
        $this->authorizeAccounting();
        $this->date = today()->toDateString();
        $this->lines = [$this->blankLine(), $this->blankLine()];
    }

    private function blankLine(): array
    {
        return ['account' => '', 'debit' => '', 'credit' => '', 'memo' => ''];
    }

    public function addLine(): void
    {
        $this->authorizeAccounting();
        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        $this->authorizeAccounting();
        if (count($this->lines) > 2) {
            unset($this->lines[$index]);
            $this->lines = array_values($this->lines);
        }
    }

    public function save(JournalPoster $poster)
    {
        $this->authorizeAccounting();

        $this->validate([
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines.*.debit' => ['nullable', 'integer', 'min:0'],
            'lines.*.credit' => ['nullable', 'integer', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ], [
            'date.required' => 'Tanggal wajib diisi.',
            'date.date' => 'Tanggal tidak valid.',
            'description.required' => 'Keterangan jurnal wajib diisi.',
            'lines.*.debit.integer' => 'Debit harus berupa bilangan bulat rupiah.',
            'lines.*.debit.min' => 'Debit tidak boleh negatif.',
            'lines.*.credit.integer' => 'Kredit harus berupa bilangan bulat rupiah.',
            'lines.*.credit.min' => 'Kredit tidak boleh negatif.',
        ]);

        $payload = [];
        foreach ($this->lines as $i => $line) {
            if ($line['account'] === '' && (int) $line['debit'] === 0 && (int) $line['credit'] === 0) {
                continue; // untouched row
            }
            if ($line['account'] === '') {
                $this->addError("lines.$i.account", 'Pilih akun untuk baris ini.');

                return null;
            }
            $payload[] = [
                'account' => $line['account'],
                'debit' => (int) $line['debit'],
                'credit' => (int) $line['credit'],
                'memo' => $line['memo'] !== '' ? $line['memo'] : null,
            ];
        }

        $ok = $this->attempt(fn () => $poster->post(Carbon::parse($this->date), $this->description, $payload), 'journal');

        if ($ok) {
            session()->flash('status', 'Jurnal manual dicatat.');

            return $this->redirectRoute('accounting.journals');
        }

        return null;
    }

    public function render()
    {
        $totalDebit = collect($this->lines)->sum(fn ($l) => max((int) $l['debit'], 0));
        $totalCredit = collect($this->lines)->sum(fn ($l) => max((int) $l['credit'], 0));

        // Months are closed in order, so the picker starts at the month after the latest closed one.
        $latest = ClosedPeriod::orderByDesc('year')->orderByDesc('month')->first();
        $minDate = $latest ? Carbon::create($latest->year, $latest->month, 1)->addMonth()->toDateString() : null;

        return view('livewire.accounting.journal-form', [
            'accounts' => Account::where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'totalDebit' => $totalDebit,
            'totalCredit' => $totalCredit,
            'minDate' => $minDate,
        ]);
    }
}
