<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UpdateOnboardingController
{
    public function __invoke(Request $request): JsonResponse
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
}
