<?php

namespace Database\Seeders;

use App\Support\Navigation;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Navigation::ROLES as $name) {
            Role::findOrCreate($name, 'web');
        }
    }
}
