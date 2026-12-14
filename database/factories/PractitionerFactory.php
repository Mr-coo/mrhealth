<?php

namespace Database\Factories;

use App\Models\Poli;
use App\Models\Practitioner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Practitioner> */
class PractitionerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'dr. '.fake('id_ID')->name(),
            // Mock SatuSehat treats NIK ending 0000 as unknown, so never generate that (as PatientFactory).
            'nik' => '99'.fake()->unique()->numerify('#############').fake()->randomElement(range(1, 9)),
            'sip' => 'SIP/'.fake()->numerify('####').'/DEMO',
            'poli_id' => Poli::factory(),
            'bpjs_dpjp_code' => fake()->numerify('#####'),
        ];
    }
}
