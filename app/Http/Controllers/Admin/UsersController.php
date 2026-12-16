<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Services\Admin\CreditActivity;
use App\Services\Admin\CreditGrants;
use App\Services\GenerationCredits;
use App\Services\GenerationResults;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class UsersController
{
    public function index(Request $request): Response
    {
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 255) : '';

        $query = User::query();
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $query) => $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]));
        }

        return Inertia::render('admin/Users', [
            'search' => $search,
            'users' => $query->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(25, ['id', 'name', 'email', 'created_at', 'email_verified_at'])
                ->appends($search !== '' ? ['q' => $search] : [])->through($this->account(...)),
        ]);
    }

    public function show(User $user, GenerationResults $results, GenerationCredits $credits, CreditActivity $creditActivity, CreditGrants $creditGrants): Response
    {
        $activity = $results->query($user->id)->toBase()->select([])
            ->selectRaw('COUNT(*) AS total, MIN(generations.created_at) AS first_generation, MAX(generations.created_at) AS last_generation')
            ->firstOrFail();

        return Inertia::render('admin/UserDetail', [
            'account' => $this->account($user) + ['isAdmin' => $user->is_admin],
            'activity' => [
                'total' => (int) $activity->total,
                'firstGeneration' => $activity->first_generation !== null ? CarbonImmutable::parse($activity->first_generation, 'UTC')->toIso8601String() : null,
                'lastGeneration' => $activity->last_generation !== null ? CarbonImmutable::parse($activity->last_generation, 'UTC')->toIso8601String() : null,
            ],
            'balance' => $credits->present($credits->amounts($user)),
            'creditActivity' => $creditActivity->forUser($user),
            'creditGrantLimits' => $creditGrants->limits(),
        ]);
    }

    public function grantAdmin(Request $request, User $user): RedirectResponse
    {
        if (User::setAdminAccess($user->id, true)) {
            Log::notice('Admin access granted.', [
                'actor_user_id' => $request->user()->id,
                'target_user_id' => $user->id,
            ]);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Admin access granted.')]);
        }

        return to_route('admin.users.show', $user, status: 303);
    }

    public function grantCredits(Request $request, User $user, CreditGrants $grants): RedirectResponse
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

    /** @return array{id: int, name: string, email: string, registeredAt: string|null, verified: bool} */
    private function account(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'registeredAt' => $user->created_at?->toIso8601String(),
            'verified' => $user->hasVerifiedEmail(),
        ];
    }
}
