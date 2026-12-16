<?php

namespace App\Services\Admin;

use App\Services\GenerationCredits;
use App\Services\GenerationResults;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class GenerationReport
{
    public const STATUSES = ['sending', 'queued', 'processing', 'succeeded', 'failed', 'review'];

    public const ISSUES = [
        'needs-review' => 'needs_review',
        'delayed' => 'delayed',
        'missing-cost' => 'missing_cost',
    ];

    public function __construct(private GenerationResults $results) {}

    public function query(CarbonImmutable $now, bool $includeFailureSnapshot = false): Builder
    {
        $submissions = $this->results->snapshotQuery()->select(
            'generations.id', 'generations.user_id', 'generations.pixelforge_id',
            'generations.submission_id', 'generations.created_at', 'generations.quality',
            'states.provider_cost_nanodollars', 'states.status as provider_status', 'states.updated_at as provider_updated_at',
        )->selectRaw("COALESCE(states.status, CASE generations.submission_status
            WHEN 'sending' THEN 'sending' WHEN 'review' THEN 'review'
            WHEN 'rejected' THEN 'failed' ELSE 'queued' END) AS status")
            ->selectRaw(GenerationCredits::DEBITED_COST_SQL.' AS debited_cost')
            ->selectRaw(GenerationCredits::RESERVED_COST_SQL.' AS reserved_cost');

        if ($includeFailureSnapshot) {
            $submissions->selectRaw("CASE WHEN states.status = 'failed' THEN states.snapshot END AS failure_snapshot");
        }

        $withIssues = DB::query()->fromSub($submissions, 'submissions')->select('submissions.*')
            ->selectRaw("CASE WHEN status = 'review' THEN 1 ELSE 0 END AS needs_review")
            ->selectRaw("CASE WHEN status IN ('queued', 'processing') AND created_at <= ? THEN 1 ELSE 0 END AS delayed", [$now->subMinutes(2)])
            ->selectRaw("CASE WHEN status = 'succeeded' AND (provider_cost_nanodollars IS NULL OR debited_cost IS NULL)
                THEN 1 ELSE 0 END AS missing_cost");

        return DB::query()->fromSub($withIssues, 'report');
    }

    public function days(mixed $value): ?int
    {
        return match ($value) {
            '7' => 7,
            '30' => 30,
            '90' => 90,
            default => null,
        };
    }

    public function during(Builder $query, CarbonImmutable $today, int $days, string $column = 'created_at'): Builder
    {
        return $query->where($column, '>=', $today->subDays($days - 1))
            ->where($column, '<', $today->addDay());
    }

    public function usd(int $quarterNanodollars): string
    {
        return ($quarterNanodollars < 0 ? '-' : '').$this->results->actualCostUsd(abs($quarterNanodollars));
    }
}
