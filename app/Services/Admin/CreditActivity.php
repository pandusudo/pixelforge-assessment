<?php

namespace App\Services\Admin;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

class CreditActivity
{
    public function __construct(private GenerationReport $report) {}

    /** @return LengthAwarePaginator<int|string, array{id: string, kind: string, date: string, amount: string, generationId: int|null, adminId: int|null, adminName: string|null, reason: string|null}> */
    public function forUser(User $user): LengthAwarePaginator
    {
        $topUps = DB::table('credit_top_ups')->where('user_id', $user->id)->select('created_at')
            ->selectRaw("'demo-top-up' AS kind, CAST(purchase_id AS TEXT) AS reference_id, CAST(NULL AS BIGINT) AS generation_id,
                amount_quarter_nanodollars AS amount, CAST(NULL AS BIGINT) AS admin_id, NULL AS admin_name, NULL AS reason");

        $generationActivity = $this->report->query(now('UTC')->toImmutable())->where('user_id', $user->id)
            ->where(fn (Builder $query) => $query->where('reserved_cost', '>', 0)->orWhere('debited_cost', '>', 0))
            ->select('created_at')->selectRaw("CASE WHEN reserved_cost > 0 THEN 'reserved' ELSE 'debited' END AS kind,
                CAST(id AS TEXT) AS reference_id, id AS generation_id,
                CASE WHEN reserved_cost > 0 THEN reserved_cost ELSE debited_cost END AS amount,
                CAST(NULL AS BIGINT) AS admin_id, NULL AS admin_name, NULL AS reason");

        $grants = DB::table('admin_credit_grants as grants')->where('grants.recipient_user_id', $user->id)
            ->leftJoin('users as admins', 'admins.id', '=', 'grants.admin_user_id')->select('grants.created_at')
            ->selectRaw("'admin-grant' AS kind, CAST(grants.request_id AS TEXT) AS reference_id, CAST(NULL AS BIGINT) AS generation_id,
                grants.amount_quarter_nanodollars AS amount, grants.admin_user_id AS admin_id, admins.name AS admin_name, grants.reason");

        return DB::query()->fromSub($topUps->unionAll($generationActivity)->unionAll($grants), 'credit_activity')
            ->orderByDesc('created_at')->orderBy('kind')->orderByDesc('reference_id')->paginate(25)
            ->through(fn (stdClass $entry) => [
                'id' => $entry->kind.':'.$entry->reference_id,
                'kind' => (string) $entry->kind,
                'date' => CarbonImmutable::parse($entry->created_at, 'UTC')->toIso8601String(),
                'amount' => $this->report->usd((int) $entry->amount),
                'generationId' => $entry->generation_id !== null ? (int) $entry->generation_id : null,
                'adminId' => $entry->admin_id !== null ? (int) $entry->admin_id : null,
                'adminName' => $entry->admin_name !== null ? (string) $entry->admin_name : null,
                'reason' => $entry->reason !== null ? (string) $entry->reason : null,
            ]);
    }
}
