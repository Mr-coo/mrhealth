<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Patient> */
class PatientFactory extends Factory
{
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());
        $faker = fake('id_ID');

        return [
            // Mock BPJS/Dukcapil treat NIK ending 0000 as unknown, so never generate that.
            'nik' => '99'.fake()->unique()->numerify('##########').fake()->numerify('###').fake()->randomElement(range(1, 9)),
            'no_bpjs' => null,
            'name' => $gender === Gender::L ? $faker->name('male') : $faker->name('female'),
            'gender' => $gender,
            'birth_date' => fake()->dateTimeBetween('-80 years', '-1 year')->format('Y-m-d'),
            'address' => $faker->streetAddress().', '.$faker->city(),
            'phone' => '08'.fake()->numerify('##########'),
        ];
    }

    /** 13-digit card number starting 000; last digit 0-8 (mock treats 9 as inactive). */
    public function withBpjs(): static
    {
        return $this->state(fn () => [
            'no_bpjs' => '000'.fake()->unique()->numerify('#########').fake()->randomElement(range(0, 8)),
        ]);
    }
}
