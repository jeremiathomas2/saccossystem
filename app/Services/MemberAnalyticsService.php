<?php

namespace App\Services;

use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Member-scoped analytics aggregation for the member portal dashboard.
 *
 * Reuses the period/granularity/bucket machinery of AnalyticsService but every
 * query is pinned to a single member_id, so a member only ever sees their own
 * savings, shares, loans, repayments and support activity. Nothing is
 * fabricated; empty ranges produce explicit empty states.
 */
class MemberAnalyticsService extends AnalyticsService
{
    public function __construct(protected Member $member)
    {
        // Members have no staff user context; staff-only helpers stay inert.
        $this->user = null;
    }

    /**
     * Cache key must include the member — the parent key would collide
     * across members because there is no staff user to scope it.
     */
    public function build(array $input): array
    {
        $filters = $this->normalise($input);
        $key = 'member-analytics:'.$this->member->id.':'.md5(json_encode($filters));

        return Cache::remember($key, now()->addMinutes(3), fn () => $this->compute($filters));
    }

    /** @return array<string, mixed> */
    protected function mw(): array
    {
        return ['member_id' => $this->member->id];
    }

    protected function compute(array $f): array
    {
        $range = $this->range($f);
        $granularity = $this->resolveGranularity($f['granularity'], $range['from'], $range['to']);

        $kpis = $this->kpis($f, $range, $granularity);
        $charts = $this->charts($f, $range, $granularity);
        $comparison = $this->comparison($f, $range);
        $activity = $this->activity($f, $range, $granularity);
        $detail = $this->detail($f, $range);

        $totalRecords = array_sum(array_map(fn ($r) => (int) $r['total'], $detail['rows']));

        return [
            'member' => [
                'member_no' => $this->member->member_no,
                'name' => $this->member->full_name,
            ],
            'meta' => [
                'period' => $f['period'],
                'periodLabel' => self::PERIODS[$f['period']],
                'range' => $range['label'],
                'previousRange' => $range['previousLabel'],
                'granularity' => $granularity,
                'granularityLabel' => self::GRANULARITIES[$granularity],
                'compare' => $f['compare'],
                'filters' => [
                    'category' => 'all',
                    'status' => 'all',
                    'branch' => 'all',
                    'from' => $f['from'],
                    'to' => $f['to'],
                ],
                'generatedAt' => now()->format('d M Y H:i'),
                'hasData' => $totalRecords > 0,
                'branchScoped' => false,
            ],
            'kpis' => $kpis,
            'charts' => $charts,
            'comparison' => $comparison,
            'activity' => $activity,
            'detail' => $detail,
            'filterOptions' => ['categories' => [], 'statuses' => [], 'branches' => []],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function kpis(array $f, array $range, string $granularity): array
    {
        $mw = $this->mw();

        $defs = [
            [
                'key' => 'savings_in', 'label' => 'Savings in', 'unit' => 'money',
                'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'deposit'] + $mw,
            ],
            [
                'key' => 'savings_out', 'label' => 'Savings out', 'unit' => 'money',
                'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'withdrawal'] + $mw,
            ],
            [
                'key' => 'shares', 'label' => 'Share purchases', 'unit' => 'money',
                'table' => 'share_transactions', 'date' => 'transacted_on', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => $mw,
            ],
            [
                'key' => 'repayments', 'label' => 'Loan repayments', 'unit' => 'money',
                'table' => 'loan_repayments', 'date' => 'paid_on', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => $mw,
            ],
            [
                'key' => 'applications', 'label' => 'Loan applications', 'unit' => 'number',
                'table' => 'loans', 'date' => 'applied_on', 'dt' => false, 'agg' => 'COUNT(*)',
                'wheres' => $mw,
            ],
            [
                'key' => 'tickets', 'label' => 'Support tickets', 'unit' => 'number',
                'table' => 'tickets', 'date' => 'created_at', 'dt' => true, 'agg' => 'COUNT(*)',
                'wheres' => $mw,
            ],
        ];

        $sparkGranularity = $this->sparkGranularity($range);

        $out = [];
        foreach ($defs as $def) {
            $current = $this->scalar($def['table'], $def['date'], $def['dt'], $def['agg'], $range['from'], $range['to'], $def['wheres']);
            $previous = $f['compare']
                ? $this->scalar($def['table'], $def['date'], $def['dt'], $def['agg'], $range['prevFrom'], $range['prevTo'], $def['wheres'])
                : 0.0;

            [, $spark] = $this->series(
                $def['table'], $def['date'], $def['dt'], $def['agg'],
                $range['from'], $range['to'], $sparkGranularity, $def['wheres']
            );

            [$dir, $change] = $f['compare']
                ? growth_badge($current, $previous)
                : ['flat', ''];

            $out[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'unit' => $def['unit'],
                'value' => $current,
                'display' => $def['unit'] === 'money' ? money_short($current) : number_format($current),
                'previous' => $previous,
                'previousDisplay' => $def['unit'] === 'money' ? money_short($previous) : number_format($previous),
                'direction' => $dir,
                'change' => $change,
                'spark' => $spark,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function charts(array $f, array $range, string $granularity): array
    {
        $mw = $this->mw();
        $charts = [];

        // --- Main trend: the member's own money flows ----------------------
        [$labels, $savingsIn] = $this->series('savings_transactions', 'value_date', false, 'COALESCE(SUM(amount), 0)', $range['from'], $range['to'], $granularity, ['type' => 'deposit'] + $mw);
        [, $savingsOut] = $this->series('savings_transactions', 'value_date', false, 'COALESCE(SUM(amount), 0)', $range['from'], $range['to'], $granularity, ['type' => 'withdrawal'] + $mw);
        [, $repayments] = $this->series('loan_repayments', 'paid_on', false, 'COALESCE(SUM(amount), 0)', $range['from'], $range['to'], $granularity, $mw);
        [, $applications] = $this->series('loans', 'applied_on', false, 'COUNT(*)', $range['from'], $range['to'], $granularity, $mw);

        $charts['trend'] = [
            'id' => 'trend',
            'type' => 'area',
            'title' => 'Your money flow',
            'subtitle' => 'Savings in/out, loan repayments and applications',
            'format' => 'money',
            'labels' => $labels,
            'drillDimension' => 'trend',
            'series' => [
                ['name' => 'Savings in', 'data' => $savingsIn, 'format' => 'money'],
                ['name' => 'Savings out', 'data' => $savingsOut, 'format' => 'money'],
                ['name' => 'Repayments', 'data' => $repayments, 'format' => 'money'],
                ['name' => 'Applications', 'data' => $applications, 'format' => 'number'],
            ],
        ];

        // --- Distributions -------------------------------------------------
        [$savTypeLabels, $savTypeValues] = $this->distribution('savings_transactions', 'type', 'COUNT(*)', $range['from'], $range['to'], false, 'value_date', $mw, 6);
        $charts['savings_type'] = [
            'id' => 'savings_type',
            'type' => 'donut',
            'title' => 'Savings transactions by type',
            'subtitle' => $range['label'],
            'format' => 'number',
            'labels' => $savTypeLabels,
            'values' => $savTypeValues,
            'drillField' => 'savings_type',
        ];

        [$loanStatusLabels, $loanStatusValues] = $this->distribution('loans', 'status', 'COUNT(*)', null, null, false, null, $mw, 10);
        $charts['loan_status'] = [
            'id' => 'loan_status',
            'type' => 'donut',
            'title' => 'Your loans by status',
            'subtitle' => 'All applications on record',
            'format' => 'number',
            'labels' => $loanStatusLabels,
            'values' => $loanStatusValues,
            'drillField' => 'loan_status',
        ];

        [$shareTypeLabels, $shareTypeValues] = $this->distribution('share_transactions', 'type', 'COUNT(*)', null, null, false, null, $mw, 6);
        $charts['share_type'] = [
            'id' => 'share_type',
            'type' => 'donut',
            'title' => 'Share transactions by type',
            'subtitle' => 'All share activity on record',
            'format' => 'number',
            'labels' => $shareTypeLabels,
            'values' => $shareTypeValues,
            'drillField' => 'share_type',
        ];

        [$ticketStatusLabels, $ticketStatusValues] = $this->distribution('tickets', 'status', 'COUNT(*)', null, null, false, null, $mw, 8);
        $charts['ticket_status'] = [
            'id' => 'ticket_status',
            'type' => 'donut',
            'title' => 'Support tickets by status',
            'subtitle' => 'All tickets you have raised',
            'format' => 'number',
            'labels' => $ticketStatusLabels,
            'values' => $ticketStatusValues,
            'drillField' => 'ticket_status',
        ];

        return $charts;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, chart: array<string, mixed>}
     */
    protected function comparison(array $f, array $range): array
    {
        $mw = $this->mw();

        $metrics = [
            ['label' => 'Savings in', 'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'deposit'] + $mw],
            ['label' => 'Savings out', 'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'withdrawal'] + $mw],
            ['label' => 'Share purchases', 'table' => 'share_transactions', 'date' => 'transacted_on', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => $mw],
            ['label' => 'Loan repayments', 'table' => 'loan_repayments', 'date' => 'paid_on', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => $mw],
            ['label' => 'Loan applications', 'table' => 'loans', 'date' => 'applied_on', 'dt' => false, 'unit' => 'number', 'agg' => 'COUNT(*)', 'wheres' => $mw],
            ['label' => 'Support tickets', 'table' => 'tickets', 'date' => 'created_at', 'dt' => true, 'unit' => 'number', 'agg' => 'COUNT(*)', 'wheres' => $mw],
        ];

        $rows = [];
        foreach ($metrics as $m) {
            $current = $this->scalar($m['table'], $m['date'], $m['dt'], $m['agg'], $range['from'], $range['to'], $m['wheres']);
            $previous = $this->scalar($m['table'], $m['date'], $m['dt'], $m['agg'], $range['prevFrom'], $range['prevTo'], $m['wheres']);
            [$dir, $change] = growth_badge($current, $previous);

            $rows[] = [
                'label' => $m['label'],
                'unit' => $m['unit'],
                'current' => $current,
                'previous' => $previous,
                'currentDisplay' => $m['unit'] === 'money' ? money_short($current) : number_format($current),
                'previousDisplay' => $m['unit'] === 'money' ? money_short($previous) : number_format($previous),
                'direction' => $dir,
                'change' => $change,
            ];
        }

        // Grouped comparison chart uses the money metrics only so the shared
        // axis stays meaningful (counts live in the rows table below).
        $moneyRows = array_values(array_filter($rows, fn ($r) => $r['unit'] === 'money'));

        return [
            'rows' => $rows,
            'chart' => [
                'id' => 'comparison_metrics',
                'type' => 'grouped',
                'title' => 'Money movement — current vs previous period',
                'subtitle' => $range['label'].' against '.$range['previousLabel'],
                'format' => 'money',
                'labels' => array_map(fn ($r) => $r['label'], $moneyRows),
                'series' => [
                    ['name' => 'Current', 'data' => array_map(fn ($r) => $r['current'], $moneyRows), 'format' => 'money'],
                    ['name' => 'Previous', 'data' => array_map(fn ($r) => $r['previous'], $moneyRows), 'format' => 'money'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function activity(array $f, array $range, string $granularity): array
    {
        $mw = $this->mw();

        [$labels, $counts] = $this->series('savings_transactions', 'value_date', false, 'COUNT(*)', $range['from'], $range['to'], $granularity, $mw);
        [$channelLabels, $channelValues] = $this->distribution('savings_transactions', 'channel', 'COUNT(*)', $range['from'], $range['to'], false, 'value_date', $mw, 6);

        $peakLabel = null;
        $peakValue = 0.0;
        foreach ($counts as $i => $value) {
            if ($value > $peakValue) {
                $peakValue = $value;
                $peakLabel = $labels[$i] ?? null;
            }
        }

        $total = array_sum($counts);

        return [
            'gated' => false,
            'total' => $total,
            'peakLabel' => $peakLabel,
            'peakValue' => $peakValue,
            'chart' => [
                'id' => 'activity',
                'type' => 'bar',
                'title' => 'Account activity over time',
                'subtitle' => 'Your savings transactions per '.$granularity,
                'format' => 'number',
                'labels' => $labels,
                'series' => [
                    ['name' => 'Transactions', 'data' => $counts, 'format' => 'number'],
                ],
            ],
            'actions' => [
                'labels' => $channelLabels,
                'values' => $channelValues,
            ],
            'users' => [],
        ];
    }

    /**
     * @return array{columns: list<string>, rows: list<array<string, mixed>>}
     */
    protected function detail(array $f, array $range): array
    {
        $mw = $this->mw();

        $domains = [
            ['label' => 'Savings transactions', 'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false,
                'done' => ['posted'], 'pending' => ['pending'], 'failed' => ['reversed', 'failed']],
            ['label' => 'Share transactions', 'table' => 'share_transactions', 'date' => 'transacted_on', 'dt' => false,
                'done' => ['posted'], 'pending' => ['pending'], 'failed' => ['reversed']],
            ['label' => 'Loan applications', 'table' => 'loans', 'date' => 'applied_on', 'dt' => false,
                'done' => ['active', 'disbursed', 'closed'], 'pending' => ['submitted', 'under_review', 'recommended', 'approved'], 'failed' => ['rejected', 'cancelled']],
            ['label' => 'Loan repayments', 'table' => 'loan_repayments', 'date' => 'paid_on', 'dt' => false,
                'done' => ['posted', 'paid'], 'pending' => ['pending'], 'failed' => ['reversed', 'failed']],
            ['label' => 'Support tickets', 'table' => 'tickets', 'date' => 'created_at', 'dt' => true,
                'done' => ['closed', 'resolved'], 'pending' => ['open', 'in_progress', 'pending'], 'failed' => ['rejected', 'cancelled']],
        ];

        $rows = [];
        $totals = [];

        foreach ($domains as $domain) {
            $base = $mw;

            $total = (int) $this->scalar($domain['table'], $domain['date'], $domain['dt'], 'COUNT(*)', $range['from'], $range['to'], $base);
            $done = $this->hasColumn($domain['table'], 'status')
                ? (int) $this->scalar($domain['table'], $domain['date'], $domain['dt'], 'COUNT(*)', $range['from'], $range['to'], array_merge($base, ['status' => $domain['done']]))
                : $total;
            $pending = $this->hasColumn($domain['table'], 'status')
                ? (int) $this->scalar($domain['table'], $domain['date'], $domain['dt'], 'COUNT(*)', $range['from'], $range['to'], array_merge($base, ['status' => $domain['pending']]))
                : 0;
            $failed = $this->hasColumn($domain['table'], 'status')
                ? (int) $this->scalar($domain['table'], $domain['date'], $domain['dt'], 'COUNT(*)', $range['from'], $range['to'], array_merge($base, ['status' => $domain['failed']]))
                : 0;

            $previous = (int) $this->scalar($domain['table'], $domain['date'], $domain['dt'], 'COUNT(*)', $range['prevFrom'], $range['prevTo'], $base);
            [$dir, $change] = growth_badge((float) $total, (float) $previous);

            $totals[] = $total;

            $rows[] = [
                'label' => $domain['label'],
                'total' => $total,
                'completed' => $done,
                'pending' => $pending,
                'failed' => $failed,
                'share' => 0.0,
                'growth' => $change,
                'growthDirection' => $dir,
                'completion' => $total > 0 ? round($done / $total * 100, 1) : 0.0,
                'previous' => $previous,
            ];
        }

        $grand = array_sum($totals) ?: 1;
        foreach ($rows as &$row) {
            $row['share'] = round($row['total'] / $grand * 100, 1);
        }
        unset($row);

        return [
            'columns' => ['Domain', 'Records', 'Completed', 'Pending', 'Failed', 'Share', 'Completion', 'Growth'],
            'rows' => $rows,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Drill-down (member-scoped) */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    public function drill(string $dimension, string $value, array $input): array
    {
        $f = $this->normalise($input);
        $range = $this->range($f);
        $value = trim($value);

        return match ($dimension) {
            'loan_status' => $this->drillLoanStatus($value, $range),
            'savings_type' => $this->drillSavings($value, $range),
            'share_type' => $this->drillShares($value, $range),
            'ticket_status' => $this->drillTickets($value),
            'channel' => $this->drillChannel($value, $range),
            'trend' => $this->drillTrend($value, $f, $range),
            default => $this->drillSavings($value, $range),
        };
    }

    /** Map a chart label back to the raw column value. */
    protected function rawValue(string $value): string
    {
        return strtolower(str_replace(' ', '_', $value));
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillLoanStatus(string $status, array $range): array
    {
        $base = DB::table('loans')
            ->join('loan_products', 'loan_products.id', '=', 'loans.loan_product_id')
            ->where('loans.member_id', $this->member->id)
            ->where('loans.status', $this->rawValue($status));

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(loans.principal), 0) as principal, COALESCE(SUM(loans.outstanding_balance), 0) as outstanding')
            ->first();

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('loans.loan_no as ref, loan_products.name as product, loans.principal, loans.outstanding_balance, loans.status, loans.applied_on')
            ->orderByDesc('loans.applied_on')
            ->orderByDesc('loans.id')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                (string) $r->ref,
                (string) $r->product,
                money((float) $r->principal),
                money((float) $r->outstanding_balance),
                (string) $r->status,
                $r->applied_on ? Carbon::parse($r->applied_on)->format('d M Y') : '—',
            ])->all();

        $count = (int) ($totals->c ?? 0);

        return [
            'title' => 'Your loans',
            'scope' => $status,
            'subtitle' => 'All applications on record',
            'columns' => ['Loan no', 'Product', 'Principal', 'Outstanding', 'Status', 'Applied'],
            'rows' => $rows,
            'statusColumn' => 4,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Loans', 'value' => number_format($count)],
                ['label' => 'Principal', 'value' => money_short((float) ($totals->principal ?? 0))],
                ['label' => 'Outstanding', 'value' => money_short((float) ($totals->outstanding ?? 0))],
            ],
            'empty' => $count === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillSavings(string $type, array $range): array
    {
        $base = DB::table('savings_transactions')
            ->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
            ->where('savings_transactions.member_id', $this->member->id)
            ->where('savings_transactions.type', $this->rawValue($type))
            ->whereBetween('savings_transactions.value_date', $this->bounds($range['from'], $range['to'], false));

        $count = (int) ((clone $base)->selectRaw('COUNT(*) as c')->first()->c ?? 0);
        $total = (float) ((clone $base)->selectRaw('COALESCE(SUM(savings_transactions.amount), 0) as v')->first()->v ?? 0);

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('savings_transactions.reference as ref, savings_accounts.account_no as account, savings_transactions.type, savings_transactions.amount, savings_transactions.balance_after, savings_transactions.channel, savings_transactions.value_date, savings_transactions.status')
            ->orderByDesc('savings_transactions.value_date')
            ->orderByDesc('savings_transactions.id')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                (string) $r->ref,
                (string) $r->account,
                (string) $r->type,
                money((float) $r->amount),
                money((float) $r->balance_after),
                (string) $r->channel,
                $r->value_date ? Carbon::parse($r->value_date)->format('d M Y') : '—',
                (string) $r->status,
            ])->all();

        return [
            'title' => 'Savings transactions',
            'scope' => $type,
            'subtitle' => $range['label'],
            'columns' => ['Reference', 'Account', 'Type', 'Amount', 'Balance after', 'Channel', 'Date', 'Status'],
            'rows' => $rows,
            'statusColumn' => 7,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Transactions', 'value' => number_format($count)],
                ['label' => 'Total', 'value' => money_short($total)],
            ],
            'empty' => $count === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillShares(string $type, array $range): array
    {
        $base = DB::table('share_transactions')
            ->join('share_accounts', 'share_accounts.id', '=', 'share_transactions.share_account_id')
            ->where('share_transactions.member_id', $this->member->id)
            ->where('share_transactions.type', $this->rawValue($type));

        $count = (int) ((clone $base)->selectRaw('COUNT(*) as c')->first()->c ?? 0);
        $total = (float) ((clone $base)->selectRaw('COALESCE(SUM(share_transactions.amount), 0) as v')->first()->v ?? 0);

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('share_transactions.reference as ref, share_accounts.account_no as account, share_transactions.type, share_transactions.shares, share_transactions.amount, share_transactions.transacted_on, share_transactions.status')
            ->orderByDesc('share_transactions.transacted_on')
            ->orderByDesc('share_transactions.id')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                (string) $r->ref,
                (string) $r->account,
                (string) $r->type,
                number_format((float) $r->shares),
                money((float) $r->amount),
                $r->transacted_on ? Carbon::parse($r->transacted_on)->format('d M Y') : '—',
                (string) $r->status,
            ])->all();

        return [
            'title' => 'Share transactions',
            'scope' => $type,
            'subtitle' => 'All share activity on record',
            'columns' => ['Reference', 'Account', 'Type', 'Shares', 'Amount', 'Date', 'Status'],
            'rows' => $rows,
            'statusColumn' => 6,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Transactions', 'value' => number_format($count)],
                ['label' => 'Total', 'value' => money_short($total)],
            ],
            'empty' => $count === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillTickets(string $status): array
    {
        $base = DB::table('tickets')
            ->where('member_id', $this->member->id)
            ->where('status', $this->rawValue($status));

        $count = (int) ((clone $base)->selectRaw('COUNT(*) as c')->first()->c ?? 0);

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('ticket_no as ref, category, subject, priority, status, created_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                (string) $r->ref,
                (string) $r->category,
                (string) $r->subject,
                (string) $r->priority,
                (string) $r->status,
                $r->created_at ? Carbon::parse($r->created_at)->format('d M Y H:i') : '—',
            ])->all();

        return [
            'title' => 'Support tickets',
            'scope' => $status,
            'subtitle' => 'All tickets you have raised',
            'columns' => ['Ticket', 'Category', 'Subject', 'Priority', 'Status', 'Opened'],
            'rows' => $rows,
            'statusColumn' => 4,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Tickets', 'value' => number_format($count)],
            ],
            'empty' => $count === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillChannel(string $channel, array $range): array
    {
        $base = DB::table('savings_transactions')
            ->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
            ->where('savings_transactions.member_id', $this->member->id)
            ->where('savings_transactions.channel', $this->rawValue($channel))
            ->whereBetween('savings_transactions.value_date', $this->bounds($range['from'], $range['to'], false));

        $count = (int) ((clone $base)->selectRaw('COUNT(*) as c')->first()->c ?? 0);
        $total = (float) ((clone $base)->selectRaw('COALESCE(SUM(savings_transactions.amount), 0) as v')->first()->v ?? 0);

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('savings_transactions.reference as ref, savings_accounts.account_no as account, savings_transactions.type, savings_transactions.amount, savings_transactions.value_date, savings_transactions.status')
            ->orderByDesc('savings_transactions.value_date')
            ->orderByDesc('savings_transactions.id')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                (string) $r->ref,
                (string) $r->account,
                (string) $r->type,
                money((float) $r->amount),
                $r->value_date ? Carbon::parse($r->value_date)->format('d M Y') : '—',
                (string) $r->status,
            ])->all();

        return [
            'title' => 'Savings by channel',
            'scope' => $channel,
            'subtitle' => $range['label'],
            'columns' => ['Reference', 'Account', 'Type', 'Amount', 'Date', 'Status'],
            'rows' => $rows,
            'statusColumn' => 5,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Transactions', 'value' => number_format($count)],
                ['label' => 'Total', 'value' => money_short($total)],
            ],
            'empty' => $count === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillTrend(string $label, array $f, array $range): array
    {
        $granularity = $this->resolveGranularity($f['granularity'], $range['from'], $range['to']);
        [$keys, $labels] = $this->bucketKeys($range['from'], $range['to'], $granularity);
        $index = array_search($label, $labels, true);

        $from = $range['from'];
        $to = $range['to'];

        if ($index !== false) {
            [$from, $to] = $this->bucketBounds($granularity, $keys[$index]);
        }

        $mw = $this->mw();

        $flows = [
            ['label' => 'Savings in', 'table' => 'savings_transactions', 'date' => 'value_date', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'deposit'] + $mw],
            ['label' => 'Savings out', 'table' => 'savings_transactions', 'date' => 'value_date', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'withdrawal'] + $mw],
            ['label' => 'Loan repayments', 'table' => 'loan_repayments', 'date' => 'paid_on', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => $mw],
            ['label' => 'Loan applications', 'table' => 'loans', 'date' => 'applied_on', 'agg' => 'COUNT(*)', 'wheres' => $mw],
            ['label' => 'Share purchases', 'table' => 'share_transactions', 'date' => 'transacted_on', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => $mw],
        ];

        $rows = [];
        foreach ($flows as $flow) {
            $value = $this->scalar($flow['table'], $flow['date'], false, $flow['agg'], $from, $to, $flow['wheres']);
            $records = (int) $this->scalar($flow['table'], $flow['date'], false, 'COUNT(*)', $from, $to, $flow['wheres']);

            $rows[] = [
                $flow['label'],
                $flow['agg'] === 'COUNT(*)' ? number_format($value) : money($value),
                number_format($records),
            ];
        }

        return [
            'title' => 'Flow breakdown',
            'scope' => $index === false ? 'Full range' : $label,
            'subtitle' => $from->format('d M Y').' – '.$to->format('d M Y'),
            'columns' => ['Flow', 'Value', 'Records'],
            'rows' => $rows,
            'statusColumn' => null,
            'count' => count($rows),
            'shown' => count($rows),
            'capped' => false,
            'gated' => false,
            'summary' => [],
            'empty' => false,
        ];
    }
}
