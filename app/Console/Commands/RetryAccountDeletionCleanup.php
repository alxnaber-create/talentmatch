<?php

namespace App\Console\Commands;

use App\Services\AccountDeletionService;
use Illuminate\Console\Command;

class RetryAccountDeletionCleanup extends Command
{
    protected $signature = 'linktence:retry-account-deletions';
    protected $description = 'Retry private file cleanup for account deletion requests.';

    public function handle(AccountDeletionService $deletions): int
    {
        $completed = $deletions->retryPending();
        $this->info("Completed {$completed} pending account deletion cleanup(s).");
        return self::SUCCESS;
    }
}
