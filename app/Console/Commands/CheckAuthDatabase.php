<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckAuthDatabase extends Command
{
    protected $signature = 'clinic:check-auth-database';

    protected $description = 'Check database connectivity and the tables required for clinic authentication';

    public function handle(): int
    {
        try {
            DB::connection()->getPdo();
            $this->info('Database connection: OK');
        } catch (Throwable $exception) {
            $this->error('Database connection: FAILED');
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        $missing = [];
        foreach (['users', 'personal_access_tokens'] as $table) {
            if (Schema::hasTable($table)) {
                $this->info("Required table {$table}: OK");
            } else {
                $missing[] = $table;
                $this->error("Required table {$table}: MISSING");
            }
        }

        if (! in_array('users', $missing, true) && Schema::hasColumn('users', 'email')) {
            $this->info('Authentication column users.email: OK');
        } else {
            $missing[] = 'users.email';
            $this->error('Authentication column users.email: MISSING');
        }

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }
}
