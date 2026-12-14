<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, ChartOfAccountsSeeder::class]);

        // Shared-password demo logins must never exist on a deployed instance.
        if (app()->environment(['local', 'testing'])) {
            foreach (Navigation::ROLES as $role) {
                $user = User::updateOrCreate(
                    ['email' => "{$role}@mrhealth.test"],
                    ['name' => 'Demo '.ucfirst($role), 'password' => 'password'],
                );
                $user->syncRoles($role);
            }
        }

        $this->call([Icd10Seeder::class, Icd9cmSeeder::class, DemoSeeder::class]);
    }
}
