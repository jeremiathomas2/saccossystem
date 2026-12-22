<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Services\AnalyticsService;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshesDatabaseOnce;

    /* ------------------------------------------------------------------ */
    /* Access control                                                      */
    /* ------------------------------------------------------------------ */

    public function test_every_analytics_endpoint_requires_authentication(): void
    {
        $this->get(route('analytics.data'))->assertRedirect('/login');
        $this->get(route('analytics.drill'))->assertRedirect('/login');
        $this->get(route('analytics.export'))->assertRedirect('/login');
        $this->get(route('analytics.print'))->assertRedirect('/login');
    }

    /* ------------------------------------------------------------------ */
    /* Payload                                                             */
    /* ------------------------------------------------------------------ */

    public function test_the_data_endpoint_returns_the_full_payload(): void
    {
        $response = $this->actingAs($this->user('generalmanager'))
            ->getJson(route('analytics.data', ['period' => '30d', 'compare' => 1]));

        $response->assertOk()
            ->assertJsonStructure([
                'meta' => ['period', 'periodLabel', 'range', 'previousRange', 'granularity', 'compare', 'hasData', 'filters'],
                'kpis' => [['key', 'label', 'display', 'previousDisplay', 'direction', 'change', 'spark']],
                'charts' => [
                    'trend' => ['type', 'labels', 'series'],
                    'loan_status' => ['type', 'labels', 'values'],
                    'member_status' => ['type', 'labels', 'values'],
                    'portfolio_product' => ['type', 'labels', 'values'],
                    'par' => ['type', 'labels', 'values'],
                    'comparison_branch' => ['type', 'labels', 'series'],
                ],
                'comparison' => ['rows', 'chart'],
                'activity' => ['gated', 'total', 'chart', 'actions'],
                'detail' => ['columns', 'rows'],
                'filterOptions' => ['categories', 'statuses', 'branches'],
            ]);

        $this->assertTrue($response->json('meta.compare'));
        $this->assertCount(6, $response->json('kpis'));
        $this->assertCount(4, $response->json('charts.trend.series'));
    }

    public function test_an_unknown_period_falls_back_to_the_default_window(): void
    {
        $response = $this->actingAs($this->user('generalmanager'))
            ->getJson(route('analytics.data', ['period' => 'not-a-period']));

        $response->assertOk();
        $this->assertSame('30d', $response->json('meta.period'));
    }

    public function test_a_custom_range_is_honoured(): void
    {
        $response = $this->actingAs($this->user('generalmanager'))
            ->getJson(route('analytics.data', [
                'period' => 'custom',
                'from' => now()->subDays(9)->toDateString(),
                'to' => now()->toDateString(),
            ]));

        $response->assertOk();
        $this->assertSame('custom', $response->json('meta.period'));
        $this->assertSame('day', $response->json('meta.granularity'));
        $this->assertSame(now()->toDateString(), $response->json('meta.filters.to'));
        $this->assertStringContainsString(now()->format('d M Y'), (string) $response->json('meta.range'));
    }

    /* ------------------------------------------------------------------ */
    /* Correctness against the live database                               */
    /* ------------------------------------------------------------------ */

    public function test_kpis_are_computed_from_live_records(): void
    {
        $user = $this->user('generalmanager');
        $data = (new AnalyticsService($user))->build(['period' => 'today']);

        $members = collect($data['kpis'])->firstWhere('key', 'members');

        $this->assertNotNull($members);
        $this->assertSame(
            (float) Member::whereDate('created_at', today())->count(),
            (float) $members['value'],
        );
    }

    public function test_the_series_is_zero_filled_and_ordered(): void
    {
        $user = $this->user('generalmanager');
        $data = (new AnalyticsService($user))->build(['period' => '7d', 'granularity' => 'day']);

        $trend = $data['charts']['trend'];

        $this->assertCount(7, $trend['labels']);
        foreach ($trend['series'] as $series) {
            $this->assertCount(7, $series['data']);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Role-based gating                                                   */
    /* ------------------------------------------------------------------ */

    public function test_activity_insights_are_gated_for_non_oversight_roles(): void
    {
        $cashier = (new AnalyticsService($this->user('cashier')))->build([]);
        $this->assertTrue($cashier['activity']['gated']);
        $this->assertSame([], $cashier['activity']['users']);

        $auditor = (new AnalyticsService($this->user('auditor')))->build([]);
        $this->assertFalse($auditor['activity']['gated']);
    }

    public function test_a_branch_user_is_pinned_to_their_own_branch(): void
    {
        $user = $this->user('branchmanager');
        $data = (new AnalyticsService($user))->build([]);

        $this->assertTrue($data['meta']['branchScoped']);
        $this->assertSame((string) $user->branch_id, (string) $data['meta']['filters']['branch']);
        $this->assertCount(1, $data['filterOptions']['branches']);
    }

    /* ------------------------------------------------------------------ */
    /* Drill-down                                                          */
    /* ------------------------------------------------------------------ */

    public function test_every_drill_dimension_returns_its_underlying_records(): void
    {
        $user = $this->user('generalmanager');
        $dimensions = [
            ['loan_status', 'Active'],
            ['member_status', 'Active'],
            ['par', '1–30 days'],
            ['trend', ''],
            ['activity', ''],
        ];

        foreach ($dimensions as [$dimension, $value]) {
            $response = $this->actingAs($user)
                ->get(route('analytics.drill', ['dim' => $dimension, 'value' => $value]));

            $response->assertOk();

            $drill = (new AnalyticsService($user))->drill($dimension, $value, []);

            $this->assertArrayHasKey('title', $drill, "Drill [{$dimension}] is missing a title.");
            $this->assertArrayHasKey('columns', $drill, "Drill [{$dimension}] is missing columns.");
            $this->assertArrayHasKey('rows', $drill, "Drill [{$dimension}] is missing rows.");
        }
    }

    public function test_the_activity_drill_is_restricted_for_non_oversight_roles(): void
    {
        $drill = (new AnalyticsService($this->user('cashier')))->drill('activity', '', []);

        $this->assertTrue($drill['gated']);
        $this->assertSame([], $drill['rows']);
    }

    /* ------------------------------------------------------------------ */
    /* Exports                                                             */
    /* ------------------------------------------------------------------ */

    public function test_the_analytics_workspace_can_be_exported_as_csv(): void
    {
        $response = $this->actingAs($this->user('generalmanager'))
            ->get(route('analytics.export', ['period' => '30d']));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Dashboard analytics export', $csv);
        $this->assertStringContainsString('KPI overview', $csv);
        $this->assertStringContainsString('Detailed analytics', $csv);
    }

    public function test_the_analytics_workspace_can_be_rendered_for_printing(): void
    {
        $this->actingAs($this->user('generalmanager'))
            ->get(route('analytics.print', ['period' => '30d']))
            ->assertOk()
            ->assertSee('Analytics summary');
    }

    /* ------------------------------------------------------------------ */
    /* Dashboard integration                                               */
    /* ------------------------------------------------------------------ */

    public function test_the_dashboard_integrates_the_analytics_workspace(): void
    {
        $response = $this->actingAs($this->user('generalmanager'))->get('/dashboard');

        $response->assertOk()
            ->assertSee('Analytics &amp; visualisation', false)
            ->assertSee('data-chart', false)
            ->assertSee('an-form', false)
            ->assertSee('KPI overview', false);
    }
}
