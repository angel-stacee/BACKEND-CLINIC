<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MedicineSeeder;
use Database\Seeders\TestAccountSeeder;
use LogicException;
use Tests\TestCase;

class ProductionSafetyTest extends TestCase
{
    public function test_general_seeder_is_blocked_in_production(): void
    {
        $this->app->detectEnvironment(static fn () => 'production');

        $this->expectException(LogicException::class);
        app(DatabaseSeeder::class)->run();
    }

    public function test_inventory_seeder_is_blocked_in_production(): void
    {
        $this->app->detectEnvironment(static fn () => 'production');

        $this->expectException(LogicException::class);
        app(MedicineSeeder::class)->run();
    }

    public function test_test_accounts_are_blocked_in_production(): void
    {
        $this->app->detectEnvironment(static fn () => 'production');

        $this->expectException(LogicException::class);
        app(TestAccountSeeder::class)->run();
    }
}
