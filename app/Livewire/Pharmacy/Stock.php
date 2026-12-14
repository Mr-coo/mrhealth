<?php

namespace App\Livewire\Pharmacy;

use App\Livewire\Concerns\LoadsPage;
use App\Models\Medicine;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Stok obat')]
class Stock extends Component
{
    use LoadsPage;
    use WithPagination;

    public string $q = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'farmasi']), 403);
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        [$rows, $error] = $this->loadPage(fn () => Medicine::query()
            ->when($this->q !== '', fn ($query) => $query->where(
                fn ($w) => $w->where('name', 'like', '%'.$this->q.'%')->orWhere('kfa_code', 'like', '%'.$this->q.'%')
            ))
            ->orderBy('name')
            ->paginate(15));

        return view('livewire.pharmacy.stock', ['rows' => $rows, 'error' => $error]);
    }
}
