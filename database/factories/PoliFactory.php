<?php

namespace Database\Factories;

use App\Models\Poli;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Poli> */
class PoliFactory extends Factory
{
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->lexify('???'));

        return ['name' => 'Poli '.$code, 'code' => $code, 'bpjs_code' => $code];
    }
}
