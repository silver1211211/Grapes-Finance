<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('ADMIN_SEED_PASSWORD');
        if (!is_string($password) || $password === '') {
            $this->command?->warn('ADMIN_SEED_PASSWORD is not set; admin seeding was skipped.');
            return;
        }

        Admin::firstOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Admin',
                'username' => 'admin',
                'password' => Hash::make($password),
                'role' => 'owner',
            ]
        );
    }
}
