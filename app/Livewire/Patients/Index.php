<?php

namespace App\Livewire\Patients;

use App\Livewire\Concerns\LoadsPage;
use App\Models\Patient;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Pasien')]
class Index extends Component
{
    use LoadsPage;
    use WithPagination;

    #[Url(as: 'q')]
    public string $q = '';

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        [$patients, $error] = $this->loadPage(function () {
            $term = trim($this->q);

            return Patient::query()
                ->when($term !== '', function ($query) use ($term) {
                    $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                    $query->where(fn ($w) => $w->where('name', 'like', $like)
                        ->orWhere('nik', 'like', $like)
                        ->orWhere('no_rm', 'like', $like));
                })
                ->orderBy('no_rm')
                ->paginate(15);
        });

        return view('livewire.patients.index', ['patients' => $patients, 'error' => $error]);
    }
}
