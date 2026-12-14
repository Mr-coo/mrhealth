<?php

namespace App\Livewire\Patients;

use App\Models\Patient;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Detail pasien')]
class Show extends Component
{
    public Patient $patient;

    public function render()
    {
        return view('livewire.patients.show');
    }
}
