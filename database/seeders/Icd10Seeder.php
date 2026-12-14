<?php

namespace Database\Seeders;

use App\Models\Icd10;
use Illuminate\Database\Seeder;

class Icd10Seeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        Icd10::upsert($this->rows('icd10.csv'), ['code'], ['name']);
    }
}
