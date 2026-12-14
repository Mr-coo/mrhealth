<?php

namespace Database\Factories;

use App\Models\MedicalService;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalService> */
class MedicalServiceFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->words(3, true), 'price' => fake()->numberBetween(2, 20) * 10000, 'icd9cm_code' => null];
    }
}
