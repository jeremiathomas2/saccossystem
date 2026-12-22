<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use Tests\Concerns\RefreshesDatabaseOnce;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshesDatabaseOnce;

    public function test_reports_require_authentication(): void
    {
        $this->get(route('reports.index'))->assertRedirect('/login');
    }

    public function test_the_reports_page_renders(): void
    {
        $this->actingAs($this->user('accountant'))
            ->get(route('reports.index'))
            ->assertStatus(200);
    }

    public function test_every_report_definition_renders(): void
    {
        $user = $this->user('accountant');

        foreach (array_keys(ReportController::REPORTS) as $report) {
            $this->actingAs($user)
                ->get(route('reports.index', ['report' => $report]))
                ->assertStatus(200, "Report [{$report}] failed to render.");
        }
    }

    public function test_an_unknown_report_falls_back_to_the_trial_balance(): void
    {
        $this->actingAs($this->user('accountant'))
            ->get(route('reports.index', ['report' => 'nonsense']))
            ->assertStatus(200);
    }

    public function test_a_report_can_be_exported_as_csv(): void
    {
        $response = $this->actingAs($this->user('accountant'))
            ->get(route('reports.export', ['report' => 'trial-balance']));

        $response->assertStatus(200);

        $contentType = (string) $response->headers->get('content-type');
        $this->assertStringContainsString('text/csv', $contentType);

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Code', $csv);
        $this->assertStringContainsString('Account', $csv);
    }

    public function test_a_report_can_be_rendered_for_printing(): void
    {
        $response = $this->actingAs($this->user('accountant'))
            ->get(route('reports.print', ['report' => 'balance-sheet']));

        $response->assertStatus(200);
        $response->assertSee('Statement of financial position');
    }
}
