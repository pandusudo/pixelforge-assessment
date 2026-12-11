<?php

namespace App\Services;

use App\Models\User;

class GettingStarted
{
    public const TASKS = ['generation' => 1, 'usage' => 2, 'history' => 4];

    public function __construct(private GenerationResults $results) {}

    /** @return array<string, string>|null */
    public function tasks(?User $user): ?array
    {
        if ($user === null || $user->onboarding_step === null) {
            return null;
        }

        $mask = (int) $user->getAttribute('onboarding_skipped_tasks');
        $complete = [
            'generation' => $this->results->hasSucceeded($user->id),
            'usage' => $user->onboarding_usage_at !== null,
            'history' => $user->onboarding_history_at !== null,
        ];

        $tasks = [];
        foreach (self::TASKS as $task => $bit) {
            $tasks[$task] = ($mask & $bit) !== 0 ? 'skipped' : ($complete[$task] ? 'complete' : 'pending');
        }

        return in_array('pending', $tasks, true) ? $tasks : null;
    }
}
