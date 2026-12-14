<?php

namespace App\Services\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FinanceReport
{
    public function __construct(private GenerationReport $report) {}

    /** @return list<array{date: string, generations: int, providerCost: int, creditsUsed: int, demoTopUps: int, missingCost: int}> */
    public function daily(CarbonImmutable $now, int $days): array
    {
        $today = $now->startOfDay();
        $generations = $this->report->during($this->report->query($now), $today, $days)
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS generations,
                SUM(provider_cost_nanodollars) AS provider_cost, SUM(debited_cost) AS credits_used, SUM(missing_cost) AS missing_cost')
            ->groupByRaw('DATE(created_at)')->get()->keyBy('day');
        $topUps = $this->report->during(DB::table('credit_top_ups'), $today, $days)
            ->selectRaw('DATE(created_at) AS day, SUM(amount_quarter_nanodollars) AS amount')
            ->groupByRaw('DATE(created_at)')->pluck('amount', 'day');

        $series = [];
        for ($day = $today->subDays($days - 1); $day <= $today; $day = $day->addDay()) {
            $date = $day->toDateString();
            $series[] = [
                'date' => $date,
                'generations' => (int) ($generations[$date]->generations ?? 0),
                'providerCost' => (int) ($generations[$date]->provider_cost ?? 0) * 4,
                'creditsUsed' => (int) ($generations[$date]->credits_used ?? 0),
                'demoTopUps' => (int) ($topUps[$date] ?? 0),
                'missingCost' => (int) ($generations[$date]->missing_cost ?? 0),
            ];
        }

        return $series;
    }
}
