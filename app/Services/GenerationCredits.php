<?php

namespace App\Services;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GenerationCredits
{
    public const UNITS_PER_CENT = 40_000_000;

    public const UNITS_PER_MICRODOLLAR = 4_000; // Quarter-nanodollars per microdollar.

    public const DEBITED_COST_SQL = "CASE
        WHEN states.status = 'succeeded' AND generations.credit_reservation_quarter_nanodollars IS NOT NULL
        THEN states.actual_cost_quarter_nanodollars ELSE 0 END";

    public const RESERVED_COST_SQL = "CASE
        WHEN states.status = 'failed' OR (states.status = 'succeeded' AND states.actual_cost_quarter_nanodollars IS NOT NULL)
        THEN 0 ELSE COALESCE(generations.credit_reservation_quarter_nanodollars, 0) END";

    public function __construct(private GenerationResults $results) {}

    /** @return array{available: int, reserved: int} */
    public function amounts(User $user): array
    {
        $totals = Generation::query()
            ->where('generations.user_id', $user->id)
            ->whereNotNull('credit_reservation_quarter_nanodollars')
            ->leftJoin('pixelforge_generation_states as states', 'states.id', '=', 'generations.pixelforge_id')
            ->toBase()
            ->selectRaw('COALESCE(SUM('.self::DEBITED_COST_SQL.'), 0) AS spent')
            ->selectRaw('COALESCE(SUM('.self::RESERVED_COST_SQL.'), 0) AS reserved')->first();

        $reserved = (int) $totals->reserved;
        $topUps = (int) DB::table('credit_top_ups')->where('user_id', $user->id)->sum('amount_quarter_nanodollars');
        $adminGrants = (int) DB::table('admin_credit_grants')->where('recipient_user_id', $user->id)->sum('amount_quarter_nanodollars');
        $funded = (int) $user->getAttribute('credit_grant_quarter_nanodollars') + $topUps + $adminGrants;

        return [
            'available' => max(0, $funded - (int) $totals->spent - $reserved),
            'reserved' => $reserved,
        ];
    }

    /** @param array{available: int, reserved: int} $amounts
     * @return array{available: string, reserved: string}
     */
    public function present(array $amounts): array
    {
        return [
            'available' => $this->results->actualCostUsd($amounts['available']),
            'reserved' => $this->results->actualCostUsd($amounts['reserved']),
        ];
    }
}
