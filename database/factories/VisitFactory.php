<?php

namespace Database\Factories;

use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<\App\Models\Visit> */
class VisitFactory extends Factory
{
    public function definition(): array
    {
        $poli = Poli::factory();
        $number = fake()->unique()->numberBetween(1, 999999);

        return [
            'patient_id' => Patient::factory(),
            'poli_id' => $poli,
            'practitioner_id' => fn (array $a) => Practitioner::factory()->create(['poli_id' => $a['poli_id']])->id,
            'payer' => Payer::Umum,
            'status' => VisitStatus::Terdaftar,
            'visit_date' => today(),
            'queue_number' => $number,
            'queue_code' => 'TST-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT),
            'booking_code' => 'MRH'.today()->format('Ymd').'TST'.$number,
            'registered_by' => User::factory(),
        ];
    }
}
