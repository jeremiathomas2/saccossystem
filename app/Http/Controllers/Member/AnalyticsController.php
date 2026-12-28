<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Services\MemberAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Analytics API surface for the member portal. Every endpoint is bound to the
 * authenticated member, so members only ever aggregate their own records.
 */
class AnalyticsController extends Controller
{
    protected function analytics(Request $request): MemberAnalyticsService
    {
        return new MemberAnalyticsService($request->user('members'));
    }

    /**
     * Aggregated analytics payload as JSON.
     */
    public function data(Request $request): JsonResponse
    {
        return response()->json($this->analytics($request)->build($request->all()));
    }

    /**
     * Drill into a chart segment: the member's own records for one dimension.
     */
    public function drill(Request $request): Response
    {
        $dimension = (string) $request->query('dim', 'savings_type');
        $value = (string) $request->query('value', '');

        $drill = $this->analytics($request)->drill($dimension, $value, $request->all());

        if ($request->ajax()) {
            return response()->view('dashboard.drill', ['drill' => $drill]);
        }

        return response()->view('dashboard.drill-page', [
            'drill' => $drill,
            'pageTitle' => $drill['title'],
            'pageSubtitle' => $drill['scope'].' · '.$drill['subtitle'],
        ]);
    }

    /**
     * Flatten the analytics payload into a sectioned CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $data = $this->analytics($request)->build($request->all());
        $meta = $data['meta'];
        $filename = 'my-analytics-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($data, $meta) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['My analytics export']);
            fputcsv($out, ['Member', $data['member']['member_no'] ?? '']);
            fputcsv($out, ['Reporting period', $meta['periodLabel'].' ('.$meta['range'].')']);
            fputcsv($out, ['Comparison period', $meta['compare'] ? $meta['previousRange'] : 'not enabled']);
            fputcsv($out, ['Granularity', $meta['granularityLabel']]);
            fputcsv($out, ['Generated', $meta['generatedAt']]);
            fputcsv($out, []);

            fputcsv($out, ['KPI overview']);
            fputcsv($out, ['Metric', 'Current', 'Previous', 'Change', 'Trend']);
            foreach ($data['kpis'] as $kpi) {
                fputcsv($out, [$kpi['label'], $kpi['display'], $kpi['previousDisplay'], $kpi['change'], $kpi['direction']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Comparative analysis']);
            fputcsv($out, ['Metric', 'Current period', 'Previous period', 'Change', 'Trend']);
            foreach ($data['comparison']['rows'] as $row) {
                fputcsv($out, [$row['label'], $row['currentDisplay'], $row['previousDisplay'], $row['change'], $row['direction']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Detailed analytics']);
            fputcsv($out, $data['detail']['columns']);
            foreach ($data['detail']['rows'] as $row) {
                fputcsv($out, [
                    $row['label'],
                    $row['total'],
                    $row['completed'],
                    $row['pending'],
                    $row['failed'],
                    $row['share'].'%',
                    $row['completion'].'%',
                    $row['growth'],
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Standalone print-friendly rendering of the member analytics.
     */
    public function print(Request $request): Response
    {
        $member = $request->user('members');

        return response()->view('dashboard.print', [
            'data' => $this->analytics($request)->build($request->all()),
            'institution' => institution(),
            'title' => 'My analytics summary — '.$member->full_name,
            'generatedAt' => now(),
        ]);
    }
}
