<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\Admin\CreditGrants;
use App\Services\GenerationCredits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CreditGrantsController
{
    public function __invoke(Request $request, User $user, CreditGrants $grants): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:'.intdiv(PHP_INT_MAX, GenerationCredits::UNITS_PER_CENT)],
            'reason' => ['required', 'string', 'max:250'],
        ]);

        $grants->grant($request->user(), $user, $data['request_id'], (int) $data['amount_cents'], $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Credit grant recorded.')]);

        return to_route('admin.users.show', $user, status: 303);
    }
}
