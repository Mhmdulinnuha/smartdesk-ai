<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Admin user
        User::factory()->create([
            'name' => 'Admin SmartDesk',
            'email' => 'admin@smartdesk.com',
            'password' => Hash::make('password'),
            'role' => UserRole::Admin,
            'department' => 'IT',
            'phone' => '08123456789',
        ]);

        // Technician users
        User::factory()->create([
            'name' => 'Budi Santoso',
            'email' => 'budi@smartdesk.com',
            'password' => Hash::make('password'),
            'role' => UserRole::Technician,
            'department' => 'IT',
            'phone' => '08234567890',
        ]);

        User::factory()->create([
            'name' => 'Siti Rahayu',
            'email' => 'siti@smartdesk.com',
            'password' => Hash::make('password'),
            'role' => UserRole::Technician,
            'department' => 'IT',
            'phone' => '08345678901',
        ]);

        // Employee users (random)
        User::factory(10)->create([
            'role' => UserRole::Employee,
        ]);
    }
}
