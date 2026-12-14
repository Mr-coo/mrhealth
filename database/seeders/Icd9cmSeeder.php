<?php

namespace Database\Seeders;

use App\Models\Icd9cm;
use Illuminate\Database\Seeder;

class Icd9cmSeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        Icd9cm::upsert($this->rows('icd9cm.csv'), ['code'], ['name']);
    }
}
