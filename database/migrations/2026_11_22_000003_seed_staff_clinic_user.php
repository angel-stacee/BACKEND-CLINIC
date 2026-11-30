<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Intentionally empty: production accounts are provisioned by admins.
    }

    public function down(): void
    {
        // Don't remove users on rollback
    }
};
