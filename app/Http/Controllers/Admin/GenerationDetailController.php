<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Pixelforge\GenerationStatusCheck;
use App\Actions\Pixelforge\RefreshGenerationStatus;
use App\Models\Generation;
use App\Services\Admin\GenerationReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GenerationDetailController
{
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
