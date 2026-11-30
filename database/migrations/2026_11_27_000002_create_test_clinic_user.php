<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Intentionally empty: test accounts must only exist in test fixtures.
    }

    public function down(): void
    {
        // Preserve test data when rolling back migrations.
    }
};
