<?php

namespace Database\Factories;

use App\Models\Medicine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Medicine> */
class MedicineFactory extends Factory
{
    public function definition(): array
    {
        $cost = fake()->numberBetween(2, 50) * 100;

        return [
            'name' => fake()->unique()->words(2, true).' 500 mg',
            'kfa_code' => '93'.fake()->unique()->numerify('######'),
            'unit' => 'tablet',
            'cost_price' => $cost,
            'sell_price' => (int) round($cost * 1.3 / 100) * 100 + 100,
            'stock' => 100,
            'min_stock' => 20,
        ];
    }
}
