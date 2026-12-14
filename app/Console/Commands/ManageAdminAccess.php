<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ManageAdminAccess extends Command
{
    protected $signature = 'admin:access {action : grant or revoke} {userId : The ID of an existing user}';

    protected $description = 'Grant or revoke access to the admin dashboard';

    public function handle(): int
    {
        $action = $this->argument('action');
        if ($action !== 'grant' && $action !== 'revoke') {
            $this->error('Action must be grant or revoke.');

            return self::FAILURE;
        }

        $userId = filter_var($this->argument('userId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            $this->error('User ID must be a positive integer.');

            return self::FAILURE;
        }

        $grant = $action === 'grant';
        if (! User::setAdminAccess($userId, $grant) && ! User::query()->whereKey($userId)->exists()) {
            $this->error("User {$userId} was not found.");

            return self::FAILURE;
        }

        $status = $grant ? 'enabled' : 'disabled';
        $this->info("Admin access {$status} for user {$userId}.");

        return self::SUCCESS;
    }
}
