<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_reports_activity_and_recorded_amounts_for_the_utc_submission_period(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
        $admin = User::factory()->create(['is_admin' => true]);
        $first = User::factory()->create(['created_at' => '2026-12-08 00:00:00']);
        $second = User::factory()->create();
        $older = User::factory()->create(['created_at' => '2026-12-07 23:59:59']);

        $this->generation($first, '2026-12-08 00:00:00', 'succeeded', 800_000_000, 4_000_000_000, ['credit_reservation_quarter_nanodollars' => 4_000_000_000]);
        $this->generation($first, '2026-12-08 00:00:00', 'succeeded', 400_000_000, 2_000_000_000);
        $this->generation($older, '2026-12-07 23:59:59', 'succeeded', 800_000_000, 4_000_000_000);
        $this->generation($second, '2026-12-14 09:00:00', 'succeeded', extra: ['credit_reservation_quarter_nanodollars' => 4_000_000_000]);
        $this->generation($second, '2026-12-14 09:00:00', extra: ['submission_status' => 'rejected']);
        $this->generation($second, '2026-12-14 09:00:00', extra: ['submission_status' => 'review']);
        $this->generation($second, '2026-12-14 11:58:00', 'queued');
        $this->generation($second, '2026-12-14 11:58:01', 'processing');
        $this->topUp($first, '2026-12-08 00:00:00', 12_000_000_000);
        $this->topUp($older, '2026-12-07 23:59:59', 80_000_000_000);

        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 7]))
            ->assertInertia(fn (Assert $page) => $page->component('admin/Dashboard')
                ->where('period', 7)
                ->where('metrics.totalUsers', 4)
                ->where('metrics.newUsers', 3)
                ->where('metrics.usersWithGenerations', 2)
                ->where('metrics.generations', 7)
                ->where('metrics.succeeded', 3)
                ->where('metrics.failed', 1)
                ->where('metrics.successRate', 75)
                ->where('metrics.providerCost', '1.20')
                ->where('metrics.creditsUsed', '1.00')
                ->where('metrics.simulatedMargin', '-0.20')
                ->where('metrics.demoTopUps', '3.00')
                ->where('issues', ['needs-review' => 1, 'delayed' => 1, 'missing-cost' => 1])
                ->has('series', 7)
                ->where('series.0', ['date' => '2026-12-08', 'generations' => 2, 'providerCost' => '1.20'])
                ->where('series.1.generations', 0)
                ->where('series.6.generations', 5));

        $export = $this->get(route('admin.finance.export', ['period' => 7]))
            ->assertDownload('finance-2026-12-14-7d.csv');
        $rows = array_map(fn (string $line) => str_getcsv($line, escape: ''), explode("\n", trim($export->streamedContent())));
        $this->assertSame([
            'Date (UTC)', 'Recorded Pixelforge cost (USD)', 'Credits used (USD)',
            'Simulated margin (USD)', 'Demo top-ups (USD)', 'Generations with missing cost',
        ], $rows[0]);
        $this->assertCount(8, $rows);
        $this->assertSame(['2026-12-08', '1.20', '1.00', '-0.20', '3.00', '0'], $rows[1]);
        $this->assertSame(['2026-12-09', '0.00', '0.00', '0.00', '0.00', '0'], $rows[2]);
        $this->assertSame(['2026-12-14', '0.00', '0.00', '0.00', '0.00', '1'], $rows[7]);
    }

    public function test_overview_defaults_to_thirty_days_and_has_an_empty_series_without_submissions(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('period', 30)
                ->where('metrics.generations', 0)
                ->where('metrics.successRate', null)
                ->where('metrics.providerCost', '0.00')
                ->has('series', 30));

        $export = $this->get(route('admin.finance.export'))->assertDownload('finance-'.now('UTC')->toDateString().'-30d.csv');
        $this->assertCount(31, explode("\n", trim($export->streamedContent())));
    }

    public function test_issue_links_match_overview_counts_and_keep_filters_when_paginating(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        foreach (range(1, 26) as $number) {
            $generation = $this->generation($owner, '2026-12-14 10:00:00', extra: ['submission_status' => 'review', 'quality' => 'high']);
            if ($number === 1) {
                $oldestId = $generation->id;
            }
        }
        $this->generation($owner, '2026-11-01 10:00:00', extra: ['submission_status' => 'review']);
        $this->generation($owner, '2026-12-14 10:00:00', 'queued', extra: ['submission_status' => 'review']);
        $this->generation($owner, '2026-12-14 10:00:00', 'succeeded', extra: ['credit_reservation_quarter_nanodollars' => 10]);

        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 7]))
            ->assertInertia(fn (Assert $page) => $page->where('issues', ['needs-review' => 26, 'delayed' => 1, 'missing-cost' => 1]));

        $filters = ['period' => 7, 'issue' => 'needs-review', 'quality' => 'high', 'user' => $owner->id];
        $results = $this->get(route('admin.generations', $filters));
        $results->assertInertia(fn (Assert $page) => $page->component('admin/Generations')
            ->where('generations.total', 26)->has('generations.data', 25));

        $next = $results->viewData('page')['props']['generations']['next_page_url'];
        $this->get($next)->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', 7)->where('filters.issue', 'needs-review')
            ->where('filters.user', $owner->id)->where('filters.quality', 'high')
            ->has('generations.data', 1)->where('generations.data.0.id', $oldestId));

        foreach (['delayed', 'missing-cost'] as $issue) {
            $this->get(route('admin.generations', ['period' => 7, 'issue' => $issue]))
                ->assertInertia(fn (Assert $page) => $page->where('generations.total', 1));
        }
    }

    public function test_generations_searches_all_supported_ids_and_only_shares_metadata(): void
    {
        $generation = $this->generation(User::factory()->create(), '2026-12-14 09:00:00', 'succeeded', 400_000_000, 2_000_000_000);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        foreach ([$generation->id, $generation->pixelforge_id, strtoupper($generation->submission_id)] as $search) {
            $this->get(route('admin.generations', ['q' => $search, 'status' => 'succeeded']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('generations.total', 1)->where('generations.data.0.id', $generation->id)
                    ->where('generations.data.0.providerCost', '0.40')->where('generations.data.0.creditsUsed', '0.00')
                    ->missing('generations.data.0.prompt')->missing('generations.data.0.snapshot')->missing('generations.data.0.imageUrl'));
        }
    }

    public function test_user_search_and_detail_show_owned_activity_and_the_same_balance_as_usage(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create(['name' => 'Case Example', 'email' => 'case@example.test']);
        $other = User::factory()->create();

        $debited = $this->generation($owner, '2026-12-13 23:59:00', 'succeeded', 800_000_000, 4_000_000_000, ['credit_reservation_quarter_nanodollars' => 4_000_000_000]);
        $reserved = $this->generation($owner, '2026-12-14 09:00:00', 'queued', extra: ['credit_reservation_quarter_nanodollars' => 12_000_000_000]);
        $this->generation($other, '2026-12-14 10:00:00', 'succeeded');
        $this->topUp($owner, '2026-12-14 08:00:00', 8_000_000_000);
        $this->topUp($other, '2026-12-14 08:00:00', 12_000_000_000);

        $this->actingAs($admin);
        foreach (['CASE EX', 'CASE@EXAMPLE'] as $query) {
            $this->get(route('admin.users.index', ['q' => $query]))->assertInertia(fn (Assert $page) => $page
                ->component('admin/Users')->where('users.total', 1)->where('users.data.0.id', $owner->id));
        }

        $this->get(route('admin.users.show', $owner))->assertInertia(fn (Assert $page) => $page
            ->component('admin/UserDetail')->where('account.verified', true)->missing('account.password')
            ->where('activity.total', 2)->where('activity.firstGeneration', '2026-12-13T23:59:00+00:00')
            ->where('activity.lastGeneration', '2026-12-14T09:00:00+00:00')
            ->where('balance.available', '3.00')->where('balance.reserved', '3.00')
            ->where('creditActivity.total', 3)
            ->where('creditActivity.data.0.kind', 'reserved')->where('creditActivity.data.0.amount', '3.00')
            ->where('creditActivity.data.0.generationId', $reserved->id)
            ->where('creditActivity.data.1.kind', 'demo-top-up')->where('creditActivity.data.1.amount', '2.00')
            ->where('creditActivity.data.1.generationId', null)
            ->where('creditActivity.data.2.kind', 'debited')->where('creditActivity.data.2.amount', '1.00')
            ->where('creditActivity.data.2.generationId', $debited->id));
        $this->actingAs($owner)->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.available', '3.00')->where('creditBalance.reserved', '3.00'));
    }

    public function test_all_reporting_routes_require_a_verified_admin(): void
    {
        $user = User::factory()->create();
        $generation = $this->generation($user, '2026-12-14 09:00:00', 'succeeded');
        $locations = [route('admin.generations'), route('admin.generation-details.show', $generation), route('admin.users.index'), route('admin.users.show', $user), route('admin.finance.export')];
        foreach ($locations as $location) {
            $this->get($location)->assertRedirect(route('login'));
        }
        $this->actingAs($user);
        foreach ($locations as $location) {
            $this->get($location)->assertForbidden();
        }
        $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]));
        foreach ($locations as $location) {
            $this->get($location)->assertRedirect(route('verification.notice'));
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('admin.users.show', 9999))->assertNotFound();
    }

    /** @param array<string, mixed> $extra */
    private function generation(User $owner, string $submitted, ?string $status = null, ?int $providerCost = null, ?int $charge = null, array $extra = []): Generation
    {
        $generation = $owner->generations()->make($extra + [
            'pixelforge_id' => $status !== null ? 'gen_'.Str::uuid() : null,
            'submission_id' => (string) Str::uuid(),
            'prompt' => 'Private prompt',
        ]);
        $generation->forceFill(['created_at' => $submitted])->save();
        if ($status !== null) {
            DB::table('pixelforge_generation_states')->insert([
                'id' => $generation->pixelforge_id,
                'status' => $status,
                'snapshot' => '{}',
                'provider_cost_nanodollars' => $providerCost,
                'actual_cost_quarter_nanodollars' => $charge,
                'updated_at' => '2026-12-14 11:59:00',
            ]);
        }

        return $generation;
    }

    private function topUp(User $user, string $date, int $amount): void
    {
        DB::table('credit_top_ups')->insert([
            'user_id' => $user->id,
            'purchase_id' => (string) Str::uuid(),
            'created_at' => $date,
            'amount_quarter_nanodollars' => $amount,
        ]);
    }
}
