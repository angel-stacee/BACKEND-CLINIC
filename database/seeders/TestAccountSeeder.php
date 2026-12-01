<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class TestAccountSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \LogicException('Test accounts must never be created in production.');
        }

        User::updateOrCreate(
            ['email' => 'test.admin@tcc-clinic.edu'],
            [
                'name' => 'Test Admin',
                'password' => 'TestClinic123!',
                'role' => 'Admin',
            ]
        );

        User::updateOrCreate(
            ['email' => 'test.nurse@tcc-clinic.edu'],
            [
                'name' => 'Test Nurse',
                'password' => 'TestClinic123!',
                'role' => 'Nurse',
            ]
        );

        User::updateOrCreate(
            ['email' => 'test.staff@tcc-clinic.edu'],
            [
                'name' => 'Test Staff',
                'password' => 'TestClinic123!',
                'role' => 'Staff',
            ]
        );
    }
}
