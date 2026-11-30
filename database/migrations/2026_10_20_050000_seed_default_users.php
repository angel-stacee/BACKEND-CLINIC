<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Intentionally empty: production accounts are provisioned by an
        // administrator, never created or overwritten by a migration.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep user records safe on rollback
    }
};

