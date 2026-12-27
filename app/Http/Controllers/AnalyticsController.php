<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Analytics API surface for the dashboard: JSON payload, CSV export,
 * drill-down fragments and a print-friendly view. All endpoints require
 * authentication and reuse the same RBAC-aware aggregation service.
 */
class AnalyticsController extends Controller
{
    /**
     * Aggregation service bound to the authenticated user, so every endpoint
     * inherits the same role and branch scoping.
     */
    protected function analytics(): AnalyticsService
    {
        return new AnalyticsService(auth()->user());
    }

    /**
     * Aggregated analytics payload as JSON (used by the dashboard refresh flow).
     */
    public function data(Request $request): JsonResponse
    {
        return response()->json($this->analytics()->build($request->all()));
    }

    /**
     * Drill into a chart segment: the underlying records for one dimension value.
     *
     * The dashboard drawer fetches this as a bare fragment; opening the URL
     * directly returns the same result inside the full application layout so it
     * is styled and navigable on its own.
     */
    public function drill(Request $request): Response
    {
        $dimension = (string) $request->query('dim', 'loan_status');
        $value = (string) $request->query('value', '');

        $drill = $this->analytics()->drill($dimension, $value, $request->all());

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
     * Flatten the analytics payload into a sectioned CSV that mirrors the screen.
     */
    public function export(Request $request): StreamedResponse
    {
        $data = $this->analytics()->build($request->all());
        $meta = $data['meta'];
        $filename = 'dashboard-analytics-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($data, $meta) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Dashboard analytics export']);
            fputcsv($out, ['Reporting period', $meta['periodLabel'].' ('.$meta['range'].')']);
            fputcsv($out, ['Comparison period', $meta['compare'] ? $meta['previousRange'] : 'not enabled']);
            fputcsv($out, ['Granularity', $meta['granularityLabel']]);
            fputcsv($out, ['Filters', 'Product: '.$meta['filters']['category'].' | Status: '.$meta['filters']['status'].' | Branch: '.$meta['filters']['branch']]);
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
     * Standalone print-friendly rendering of the analytics dashboard.
     */
    public function print(Request $request): Response
    {
        return response()->view('dashboard.print', [
            'data' => $this->analytics()->build($request->all()),
            'institution' => institution(),
            'title' => 'Analytics summary',
            'generatedAt' => now(),
        ]);
    }
}
