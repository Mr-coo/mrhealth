<?php

namespace App\Livewire\Accounting;

use App\Accounting\JournalPoster;
use App\Livewire\Concerns\LoadsPage;
use App\Livewire\Concerns\ParsesReportDates;
use App\Livewire\Concerns\RunsActions;
use App\Models\JournalEntry;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Jurnal')]
class Journals extends Component
{
    use LoadsPage;
    use ParsesReportDates;
    use RunsActions;
    use WithPagination;

    /** Y-m month filter; empty shows every month. */
    #[Url]
    public string $month = '';

    public function mount(): void
    {
        $this->authorizeAccounting();
    }

    public function updatedMonth(): void
    {
        $this->resetPage();
    }

    /** Only hand-made entries are reversed from here; automatic ones follow their source document. */
    public function reverse(int $id): void
    {
        $this->authorizeAccounting();

        $entry = JournalEntry::findOrFail($id);
        if ($entry->source_type !== null || $entry->source_key !== null || $entry->reverses_id !== null) {
            $this->addError('action', 'Hanya jurnal manual yang dapat dibalik dari halaman ini.');

            return;
        }

        $poster = app(JournalPoster::class);
        $ok = $this->attempt(
            fn () => $poster->reverse($entry, $poster->postingDate(today()), 'koreksi manual'),
            'action',
        );

        if ($ok) {
            session()->flash('status', "Jurnal {$entry->number} dibalik dengan jurnal baru.");
        }
    }

    public function render()
    {
        [$entries, $error] = $this->loadPage(fn () => JournalEntry::query()
            ->with(['lines.account', 'reversal'])
            ->when(preg_match('/^\d{4}-\d{2}$/', $this->month), fn ($q) => $q
                ->where('date', '>=', $this->month.'-01')
                ->where('date', '<=', date('Y-m-t', strtotime($this->month.'-01'))))
            ->orderByDesc('date')->orderByDesc('id')
            ->paginate(15));

        return view('livewire.accounting.journals', compact('entries', 'error'));
    }
}
