<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GenerationResults;
use App\Services\GettingStarted;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GettingStartedController
{
    public function show(Request $request, GettingStarted $gettingStarted, GenerationResults $results): Response|RedirectResponse
    {
        $user = $request->user();
        $tasks = $gettingStarted->tasks($user);

        if ($tasks === null) {
            return to_route('generate');
        }

        return Inertia::render('GettingStarted', [
            'tasks' => $tasks,
            'credit' => $results->actualCostUsd((int) $user->getAttribute('credit_grant_quarter_nanodollars')),
            'processing' => $tasks['generation'] === 'pending' && $results->query($user->id)
                ->where(fn ($query) => $query->where(fn ($local) => $local->whereNull('states.status')->where(fn ($status) => $status
                    ->whereNull('generations.submission_status')->orWhere('generations.submission_status', 'sending')))
                    ->orWhereIn('states.status', ['queued', 'processing']))
                ->exists(),
        ]);
    }

    public function skip(Request $request, GettingStarted $gettingStarted, string $task): RedirectResponse
    {
        $user = $request->user();
        if (($gettingStarted->tasks($user)[$task] ?? null) === 'pending') {
            $bit = GettingStarted::TASKS[$task];
            User::query()->whereKey($user->id)->whereNotNull('onboarding_step')
                ->update(['onboarding_skipped_tasks' => DB::raw('onboarding_skipped_tasks | '.$bit)]);
            $user->refresh();
        }

        return to_route('getting-started');
    }

    public function updateStep(Request $request): JsonResponse
    {
        $validated = $request->validate(['step' => ['present', 'nullable', 'integer', 'in:1,2,3']]);
        $step = $validated['step'];
        $user = $request->user();
        $pending = User::query()->whereKey($user->id)->whereNotNull('onboarding_step');

        if ($step !== null) {
            $pending->where('onboarding_step', (int) $step - 1);
        }

        $pending->update(['onboarding_step' => $step]);

        return response()->json(['step' => $user->refresh()->onboarding_step]);
    }

    public function recordVisit(Request $request, GettingStarted $gettingStarted, string $task): JsonResponse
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
