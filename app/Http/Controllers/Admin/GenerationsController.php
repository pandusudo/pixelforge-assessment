<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Pixelforge\GenerationStatusCheck;
use App\Actions\Pixelforge\RefreshGenerationStatus;
use App\Models\Generation;
use App\Services\Admin\GenerationReport;
use App\Services\PixelforgePricing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class GenerationsController
{
    public function index(Request $request, GenerationReport $report): Response
    {
        $now = now('UTC')->toImmutable();
        $statuses = GenerationReport::STATUSES;
        $qualities = PixelforgePricing::QUALITIES;
        $issues = GenerationReport::ISSUES;

        $period = $report->days($request->query('period'));
        $status = $request->query('status');
        $quality = $request->query('quality');
        $issue = $request->query('issue');
        $issueColumn = is_string($issue) ? ($issues[$issue] ?? null) : null;
        $user = $request->query('user');
        $search = $request->query('q');

        $filters = [
            'period' => $period,
            'status' => in_array($status, $statuses, true) ? $status : '',
            'quality' => in_array($quality, $qualities, true) ? $quality : '',
            'issue' => $issueColumn !== null ? $issue : '',
            'user' => filter_var($user, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null,
            'q' => is_string($search) ? mb_substr(trim($search), 0, 64) : '',
        ];

        $query = $report->query($now)->join('users', 'users.id', '=', 'report.user_id');
        if ($period !== null) {
            $report->during($query, $now->startOfDay(), $period, 'report.created_at');
        }

        $query->when($filters['status'] !== '', fn (Builder $query) => $query->where('report.status', $filters['status']))
            ->when($filters['quality'] !== '', fn (Builder $query) => $query->where('report.quality', $filters['quality']))
            ->when($issueColumn !== null, fn (Builder $query) => $query->where('report.'.$issueColumn, 1))
            ->when($filters['user'] !== null, fn (Builder $query) => $query->where('report.user_id', $filters['user']));

        if ($filters['q'] !== '') {
            $query->where(function (Builder $query) use ($filters): void {
                $search = $filters['q'];
                $id = filter_var($search, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $query->where('report.pixelforge_id', $search);
                if (Str::isUuid($search)) {
                    $query->orWhere('report.submission_id', Str::lower($search));
                }
                if ($id !== false) {
                    $query->orWhere('report.id', $id);
                }
            });
        }

        $generations = $query->orderByDesc('report.created_at')->orderByDesc('report.id')
            ->paginate(25, ['report.*', 'users.name as user_name'])
            ->appends(array_filter($filters, fn ($value) => $value !== null && $value !== ''))
            ->through(fn (stdClass $row) => [
                'id' => (int) $row->id,
                'owner' => ['id' => (int) $row->user_id, 'name' => $row->user_name],
                'submittedAt' => CarbonImmutable::parse($row->created_at, 'UTC')->toIso8601String(),
                'status' => $row->status,
                'quality' => $row->quality,
                'submissionId' => $row->submission_id,
                'providerId' => $row->pixelforge_id,
                'providerCost' => $row->provider_cost_nanodollars !== null ? $report->usd((int) $row->provider_cost_nanodollars * 4) : null,
                'creditsUsed' => $row->debited_cost !== null ? $report->usd((int) $row->debited_cost) : null,
                'delayed' => (bool) $row->delayed,
                'missingCost' => (bool) $row->missing_cost,
            ]);

        return Inertia::render('admin/Generations', [
            'filters' => $filters,
            'statuses' => $statuses,
            'qualities' => $qualities,
            'generations' => $generations,
        ]);
    }

    public function show(Generation $generation, GenerationReport $report): Response
    {
        $row = $report->query(now('UTC')->toImmutable())
            ->join('users', 'users.id', '=', 'report.user_id')->where('report.id', $generation->id)
            ->firstOrFail(['report.*', 'users.name as user_name']);

        $error = $generation->getAttribute('submission_error');
        if ($row->provider_status === 'failed') {
            $snapshot = DB::table('pixelforge_generation_states')->where('id', $row->pixelforge_id)->value('snapshot');
            $error = json_decode((string) $snapshot)->error->code ?? $error;
        }

        return Inertia::render('admin/GenerationDetail', [
            'generation' => [
                'id' => (int) $row->id,
                'owner' => ['id' => (int) $row->user_id, 'name' => $row->user_name],
                'submittedAt' => CarbonImmutable::parse($row->created_at, 'UTC')->toIso8601String(),
                'providerUpdatedAt' => $row->provider_updated_at !== null ? CarbonImmutable::parse($row->provider_updated_at, 'UTC')->toIso8601String() : null,
                'status' => $row->status,
                'quality' => $row->quality,
                'submissionId' => $row->submission_id,
                'providerId' => $row->pixelforge_id,
                'errorCode' => is_string($error) && preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $error) ? $error : null,
                'providerCost' => $row->provider_cost_nanodollars !== null ? $report->usd((int) $row->provider_cost_nanodollars * 4) : null,
                'creditsUsed' => $row->debited_cost !== null ? $report->usd((int) $row->debited_cost) : null,
                'creditsReserved' => $report->usd((int) $row->reserved_cost),
                'delayed' => (bool) $row->delayed,
                'missingCost' => (bool) $row->missing_cost,
                'canCheckStatus' => RefreshGenerationStatus::canCheck($row->pixelforge_id, $row->provider_status, (bool) $row->missing_cost),
            ],
        ]);
    }

    public function refresh(Generation $generation, RefreshGenerationStatus $refresh): RedirectResponse
    {
        $result = $refresh->check($generation->id);
        Inertia::flash('toast', match ($result) {
            GenerationStatusCheck::Checked => ['type' => 'success', 'message' => __('Pixelforge status checked.')],
            GenerationStatusCheck::Deferred, GenerationStatusCheck::CoolingDown => ['type' => 'error', 'message' => __('Status check delayed. Try again shortly.')],
            GenerationStatusCheck::Ineligible => ['type' => 'error', 'message' => __('This generation is not available for a status check.')],
        });

        return to_route('admin.generation-details.show', $generation, status: 303);
    }
}
