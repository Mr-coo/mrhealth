<?php

namespace App\Livewire\Accounting;

use App\Accounting\PeriodCloser;
use App\Livewire\Concerns\ParsesReportDates;
use App\Livewire\Concerns\RunsActions;
use App\Models\ClosedPeriod;
use App\Models\JournalEntry;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Periode')]
class Periods extends Component
{
    use ParsesReportDates;
    use RunsActions;

    public function mount(): void
    {
        $this->authorizeAccounting();
    }

    public function close(int $year, int $month): void
    {
        $this->authorizeAccounting();

        $ok = $this->attempt(fn () => app(PeriodCloser::class)->close($year, $month, auth()->user()), 'period');

        if ($ok) {
            session()->flash('status', 'Periode '.Carbon::create($year, $month, 1)->translatedFormat('F Y').' ditutup.');
        }
    }

    public function render()
    {
        $periods = collect();
        $error = null;

        try {
            $closed = ClosedPeriod::with('closer')->get()->keyBy(fn ($p) => sprintf('%04d-%02d', $p->year, $p->month));
            $counts = JournalEntry::query()->selectRaw('date, count(*) as total')->groupBy('date')->get()
                ->groupBy(fn ($row) => Carbon::parse($row->date)->format('Y-m'))
                ->map(fn ($rows) => (int) $rows->sum('total'));

            $periods = $counts->keys()->merge($closed->keys())->unique()->sortDesc()->values()->map(fn (string $key) => [
                'key' => $key,
                'month' => Carbon::createFromFormat('!Y-m', $key),
                'entries' => $counts[$key] ?? 0,
                'closed' => $closed[$key] ?? null,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.accounting.periods', compact('periods', 'error'));
    }
}
