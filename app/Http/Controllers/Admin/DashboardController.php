<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\FinanceReport;
use App\Services\Admin\GenerationReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(Request $request, GenerationReport $report, FinanceReport $finance): Response
    {
        $now = now('UTC')->toImmutable();
        $today = $now->startOfDay();
        $days = $report->days($request->query('period')) ?? 30;
        $generations = $report->during($report->query($now), $today, $days);

        $totals = (clone $generations)->selectRaw("COUNT(*) AS generations, COUNT(DISTINCT user_id) AS users,
            SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) AS succeeded,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
            SUM(needs_review) AS needs_review, SUM(delayed) AS delayed")->firstOrFail();
        $finished = (int) $totals->succeeded + (int) $totals->failed;
        $daily = $finance->daily($now, $days);
        $providerCost = array_sum(array_column($daily, 'providerCost'));
        $creditsUsed = array_sum(array_column($daily, 'creditsUsed'));

        return Inertia::render('admin/Dashboard', [
            'period' => $days,
            'metrics' => [
                'totalUsers' => DB::table('users')->count(),
                'newUsers' => $report->during(DB::table('users'), $today, $days)->count(),
                'usersWithGenerations' => (int) $totals->users,
                'generations' => (int) $totals->generations,
                'succeeded' => (int) $totals->succeeded,
                'failed' => (int) $totals->failed,
                'successRate' => $finished > 0 ? round((int) $totals->succeeded * 100 / $finished, 1) : null,
                'providerCost' => $report->usd($providerCost),
                'creditsUsed' => $report->usd($creditsUsed),
                'simulatedMargin' => $report->usd($creditsUsed - $providerCost),
                'demoTopUps' => $report->usd(array_sum(array_column($daily, 'demoTopUps'))),
            ],
            'issues' => [
                'needs-review' => (int) $totals->needs_review,
                'delayed' => (int) $totals->delayed,
                'missing-cost' => array_sum(array_column($daily, 'missingCost')),
            ],
            'series' => array_map(fn (array $day) => [
                'date' => $day['date'],
                'generations' => $day['generations'],
                'providerCost' => $report->usd($day['providerCost']),
            ], $daily),
        ]);
    }
}
