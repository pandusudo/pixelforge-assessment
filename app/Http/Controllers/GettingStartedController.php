<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GenerationResults;
use App\Services\GettingStarted;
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
                ->where(fn ($query) => $query->whereNull('states.status')->orWhereIn('states.status', ['queued', 'processing']))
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
}
