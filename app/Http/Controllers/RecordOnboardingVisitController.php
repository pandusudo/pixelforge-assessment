<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GettingStarted;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecordOnboardingVisitController
{
    public function __invoke(Request $request, GettingStarted $gettingStarted, string $task): JsonResponse
    {
        $user = $request->user();
        $column = $task === 'usage' ? 'onboarding_usage_at' : 'onboarding_history_at';

        $tasks = $gettingStarted->tasks($user);
        $recorded = false;
        if (($tasks[$task] ?? null) === 'pending' && ($task === 'usage' || $tasks['generation'] !== 'pending')) {
            $recorded = User::query()->whereKey($user->id)->whereNotNull('onboarding_step')
                ->whereRaw('(onboarding_skipped_tasks & ?) = 0', [GettingStarted::TASKS[$task]])
                ->whereNull($column)->update([$column => now()]) === 1;
        }

        return response()->json(['recorded' => $recorded, 'completed' => $user->refresh()->getAttribute($column) !== null, 'gettingStartedOpen' => $gettingStarted->tasks($user) !== null]);
    }
}
