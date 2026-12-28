<?php

namespace Tests\Feature;

use App\Models\LoanProduct;
use App\Models\Member;
use App\Services\LoanService;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class MemberAnalyticsTest extends TestCase
{
    use RefreshesDatabaseOnce;

    protected function memberWithPin(): Member
    {
        $member = Member::query()->where('status', 'active')->firstOrFail();
        $member->forceFill(['mobile_pin' => '1234'])->save();

        return $member->fresh();
    }

    protected function otherMember(): Member
    {
        return Member::query()->where('status', 'active')
            ->where('id', '!=', $this->memberWithPin()->id)
            ->firstOrFail();
    }

    public function test_the_member_dashboard_renders_the_analytics_section(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/dashboard')
            ->assertOk()
            ->assertSee('My analytics')
            ->assertSee('data-chart', false)
            ->assertSee('an-form', false);
    }

    public function test_analytics_endpoints_require_member_authentication(): void
    {
        foreach (['data', 'drill', 'export', 'print'] as $endpoint) {
            $this->get('/member/analytics/'.$endpoint)->assertRedirect('/login');
        }
    }

    public function test_the_data_endpoint_returns_a_member_scoped_payload(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')->getJson('/member/analytics/data');

        $response->assertOk()
            ->assertJsonStructure([
                'member' => ['member_no', 'name'],
                'meta' => ['period', 'range', 'granularity', 'compare', 'hasData'],
                'kpis',
                'charts' => ['trend', 'savings_type', 'loan_status', 'share_type', 'ticket_status'],
                'comparison' => ['rows', 'chart'],
                'activity' => ['chart', 'actions'],
                'detail' => ['columns', 'rows'],
            ]);

        $this->assertSame($member->member_no, $response->json('member.member_no'));
    }

    public function test_period_filters_change_the_reporting_range(): void
    {
        $member = $this->memberWithPin();

        $today = $this->actingAs($member, 'members')->getJson('/member/analytics/data?period=today');
        $year = $this->actingAs($member, 'members')->getJson('/member/analytics/data?period=this_year');

        $this->assertSame('Today', $today->json('meta.periodLabel'));
        $this->assertSame('This year', $year->json('meta.periodLabel'));
        $this->assertNotSame($today->json('meta.range'), $year->json('meta.range'));
    }

    public function test_custom_date_range_is_applied(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')
            ->getJson('/member/analytics/data?period=custom&from=2020-01-01&to=2020-01-31');

        $response->assertOk();
        $this->assertStringContainsString('2020', $response->json('meta.range'));
        // A range in the distant past should hold no records for this member.
        $this->assertFalse($response->json('meta.hasData'));
    }

    public function test_compare_mode_reports_previous_period_values(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')
            ->getJson('/member/analytics/data?period=30d&compare=1');

        $response->assertOk()->assertJsonPath('meta.compare', true);

        $kpi = collect($response->json('kpis'))->firstWhere('key', 'applications');
        $this->assertArrayHasKey('previous', $kpi);
        $this->assertArrayHasKey('change', $kpi);
    }

    public function test_drill_down_only_returns_the_members_own_records(): void
    {
        $member = $this->memberWithPin();
        $other = $this->otherMember();
        $product = LoanProduct::query()->where('status', 'active')->firstOrFail();
        $principal = max(100000.0, (float) $product->min_amount);

        $ownLoan = LoanService::apply(null, [
            'member_id' => $member->id,
            'loan_product_id' => $product->id,
            'principal' => $principal,
            'term_months' => 3,
        ]);
        $otherLoan = LoanService::apply(null, [
            'member_id' => $other->id,
            'loan_product_id' => $product->id,
            'principal' => $principal,
            'term_months' => 3,
        ]);

        $response = $this->actingAs($member, 'members')
            ->get('/member/analytics/drill?dim=loan_status&value=Submitted');

        $response->assertOk()
            ->assertSee($ownLoan->loan_no)
            ->assertDontSee($otherLoan->loan_no);
    }

    public function test_drill_down_supports_trend_buckets(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/analytics/drill?dim=trend&period=30d')
            ->assertOk()
            ->assertSee('Flow breakdown');
    }

    public function test_export_returns_a_csv_download(): void
    {
        $member = $this->memberWithPin();

        $response = $this->actingAs($member, 'members')->get('/member/analytics/export');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString($member->member_no, $response->streamedContent());
    }

    public function test_print_view_renders(): void
    {
        $member = $this->memberWithPin();

        $this->actingAs($member, 'members')
            ->get('/member/analytics/print')
            ->assertOk()
            ->assertSee($member->full_name);
    }
}
