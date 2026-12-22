<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only analytics aggregation for the dashboard.
 *
 * Every figure is computed from the live database with driver-portable SQL
 * (MySQL in production, SQLite in tests). Nothing is fabricated and every
 * dataset degrades to an explicit empty state when the range holds no rows.
 */
class AnalyticsService
{
    public const PERIODS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        '90d' => 'Last 90 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_year' => 'This year',
        'custom' => 'Custom range',
    ];

    public const GRANULARITIES = [
        'auto' => 'Auto',
        'hour' => 'Hourly',
        'day' => 'Daily',
        'week' => 'Weekly',
        'month' => 'Monthly',
        'quarter' => 'Quarterly',
        'year' => 'Yearly',
    ];

    /** Loan statuses exposed to the status filter. */
    public const LOAN_STATUSES = [
        'submitted', 'under_review', 'recommended', 'approved',
        'disbursed', 'active', 'overdue', 'closed', 'rejected',
    ];

    /** Arrears bucket keys mapped to their display labels. */
    public const PAR_LABELS = [
        'current' => 'Current',
        'par30' => '1–30 days',
        'par60' => '31–60 days',
        'par90' => '61–90 days',
        'par90plus' => '90+ days',
    ];

    protected ?User $user;

    /** @var array<string, bool> */
    protected static array $columnCache = [];

    public function __construct(?User $user = null)
    {
        $this->user = $user ?? auth()->user();
    }

    /**
     * Normalise, cache and return the full analytics payload.
     */
    public function build(array $input): array
    {
        $filters = $this->normalise($input);
        $key = 'analytics:'.md5(implode('|', [
            $this->user?->getKey() ?? 'guest',
            $this->user?->dashboard() ?? 'admin',
            $this->user?->branch_id ?? 0,
            json_encode($filters),
        ]));

        return Cache::remember($key, now()->addMinutes(3), fn () => $this->compute($filters));
    }

    /* ------------------------------------------------------------------ */
    /* Filters & range                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * @return array{period:string,from:string,to:string,granularity:string,category:string,status:string,branch:string,compare:bool}
     */
    public function normalise(array $input): array
    {
        $period = (string) ($input['period'] ?? '30d');
        if (! array_key_exists($period, self::PERIODS)) {
            $period = '30d';
        }

        $granularity = (string) ($input['granularity'] ?? 'auto');
        if (! array_key_exists($granularity, self::GRANULARITIES)) {
            $granularity = 'auto';
        }

        $from = $this->validDate($input['from'] ?? null);
        $to = $this->validDate($input['to'] ?? null);

        if ($period === 'custom') {
            $from ??= now()->subDays(29)->toDateString();
            $to ??= now()->toDateString();
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
        }

        $category = (string) ($input['category'] ?? 'all');
        $status = (string) ($input['status'] ?? 'all');
        $branch = (string) ($input['branch'] ?? 'all');

        // A branch user is always pinned to their own branch.
        if ($this->isBranchScoped() && $this->user?->branch_id) {
            $branch = (string) $this->user->branch_id;
        }

        return [
            'period' => $period,
            'from' => $period === 'custom' ? $from : '',
            'to' => $period === 'custom' ? $to : '',
            'granularity' => $granularity,
            'category' => $category,
            'status' => $status,
            'branch' => $branch,
            'compare' => ! empty($input['compare']),
        ];
    }

    /**
     * @return array{from:Carbon,to:Carbon,prevFrom:Carbon,prevTo:Carbon,label:string,previousLabel:string}
     */
    protected function range(array $f): array
    {
        $now = now();
        [$from, $to] = match ($f['period']) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'custom' => [Carbon::parse($f['from'])->startOfDay(), Carbon::parse($f['to'])->endOfDay()],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };

        // Equal-length window immediately preceding the current one.
        $days = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());
        $prevTo = $from->copy()->subDay()->endOfDay();
        $prevFrom = $prevTo->copy()->subDays($days)->startOfDay();

        return [
            'from' => $from,
            'to' => $to,
            'prevFrom' => $prevFrom,
            'prevTo' => $prevTo,
            'label' => $this->rangeLabel($from, $to, $f['period']),
            'previousLabel' => $this->rangeLabel($prevFrom, $prevTo, 'custom'),
        ];
    }

    protected function rangeLabel(Carbon $from, Carbon $to, string $period): string
    {
        if ($from->isSameDay($to)) {
            return $from->format('d M Y');
        }

        return $from->format('d M Y').' – '.$to->format('d M Y');
    }

    protected function resolveGranularity(string $requested, Carbon $from, Carbon $to): string
    {
        if ($requested !== 'auto') {
            return $requested;
        }

        $days = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());

        return match (true) {
            $days <= 2 => 'hour',
            $days <= 31 => 'day',
            $days <= 120 => 'week',
            $days <= 550 => 'month',
            $days <= 1500 => 'quarter',
            default => 'year',
        };
    }

    protected function validDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function isBranchScoped(): bool
    {
        return $this->user?->dashboard() === 'branch' && (bool) $this->user?->branch_id;
    }

    /**
     * Sensitive activity datasets are only exposed to oversight roles.
     */
    protected function canViewActivity(): bool
    {
        if (! $this->user) {
            return false;
        }

        if ($this->user->isSuperAdmin() || $this->user->hasPermission('systemlog.view')) {
            return true;
        }

        return in_array($this->user->dashboard(), ['admin', 'audit', 'compliance', 'governance'], true);
    }

    /* ------------------------------------------------------------------ */
    /* Query helpers                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * Exclude soft-deleted rows from raw table queries, where supported.
     */
    protected function notTrashed(\Illuminate\Database\Query\Builder $query, string $table): void
    {
        if ($this->hasColumn($table, 'deleted_at')) {
            $query->whereNull($table.'.deleted_at');
        }
    }

    protected function hasColumn(string $table, string $column): bool
    {
        $key = $table.'.'.$column;
        if (! array_key_exists($key, self::$columnCache)) {
            try {
                self::$columnCache[$key] = Schema::hasColumn($table, $column);
            } catch (\Throwable) {
                self::$columnCache[$key] = false;
            }
        }

        return self::$columnCache[$key];
    }

    /** @return array{0:string,1:string} */
    protected function bounds(Carbon $from, Carbon $to, bool $datetime): array
    {
        return $datetime
            ? [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()]
            : [$from->copy()->toDateString(), $to->copy()->toDateString()];
    }

    /**
     * Portable "period key" expression — DATE_FORMAT on MySQL, strftime on SQLite.
     * Both understand the same %Y/%m/%d/%H tokens.
     */
    protected function periodExpression(string $column, string $format): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('{$format}', {$column})"
            : "DATE_FORMAT({$column}, '{$format}')";
    }

    /**
     * Ordered bucket keys + display labels for a granularity.
     *
     * @return array{0:list<string>,1:list<string>}
     */
    protected function bucketKeys(Carbon $from, Carbon $to, string $granularity): array
    {
        $keys = [];
        $labels = [];
        $cursor = $from->copy();

        switch ($granularity) {
            case 'hour':
                $cursor = $from->copy()->startOfHour();
                $end = $to->copy()->endOfHour();
                while ($cursor <= $end) {
                    $keys[] = $cursor->format('Y-m-d H');
                    $labels[] = $cursor->format('H:00');
                    $cursor->addHour();
                }
                break;

            case 'week':
                $cursor = $from->copy()->startOfWeek(Carbon::MONDAY);
                $end = $to->copy()->endOfWeek(Carbon::SUNDAY);
                while ($cursor <= $end) {
                    $keys[] = $cursor->format('Y-m-d');
                    $labels[] = 'W'.$cursor->isoWeek;
                    $cursor->addWeek();
                }
                break;

            case 'month':
                $cursor = $from->copy()->startOfMonth();
                $end = $to->copy()->startOfMonth();
                while ($cursor <= $end) {
                    $keys[] = $cursor->format('Y-m');
                    $labels[] = $cursor->format('M Y');
                    $cursor->addMonthNoOverflow();
                }
                break;

            case 'quarter':
                $cursor = $from->copy()->firstOfQuarter()->startOfQuarter();
                $end = $to->copy()->startOfQuarter();
                while ($cursor <= $end) {
                    $keys[] = $cursor->format('Y-m');
                    $labels[] = 'Q'.$cursor->quarter.' '.$cursor->format('Y');
                    $cursor->addQuarter();
                }
                break;

            case 'year':
                $cursor = $from->copy()->startOfYear();
                $end = $to->copy()->startOfYear();
                while ($cursor <= $end) {
                    $keys[] = $cursor->format('Y');
                    $labels[] = $cursor->format('Y');
                    $cursor->addYear();
                }
                break;

            default: // day
                $cursor = $from->copy()->startOfDay();
                $end = $to->copy()->startOfDay();
                while ($cursor <= $end) {
                    $keys[] = $cursor->format('Y-m-d');
                    $labels[] = $cursor->format('d M');
                    $cursor->addDay();
                }
        }

        if ($keys === []) {
            $keys = [$from->format('Y-m-d')];
            $labels = [$from->format('d M')];
        }

        return [$keys, $labels];
    }

    /** Coarse grouping granularity + format used at the SQL level. */
    protected function coarse(string $granularity): string
    {
        return match ($granularity) {
            'hour' => '%Y-%m-%d %H',
            'month', 'quarter' => '%Y-%m',
            'year' => '%Y',
            default => '%Y-%m-%d',
        };
    }

    /** Map a raw SQL period key onto an ordered bucket key. */
    protected function mapKey(string $raw, string $granularity): string
    {
        if ($raw === '') {
            return '';
        }

        return match ($granularity) {
            'week' => Carbon::parse($raw)->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            'quarter' => Carbon::parse($raw.'-01')->startOfQuarter()->format('Y-m'),
            default => $raw,
        };
    }

    /**
     * Build a zero-filled, ordered time series from a single aggregate query.
     *
     * @param  array<string, mixed>  $wheres
     * @return array{0:list<string>,1:list<float>}  [labels, values]
     */
    protected function series(
        string $table,
        string $dateColumn,
        bool $datetime,
        string $aggregate,
        Carbon $from,
        Carbon $to,
        string $granularity,
        array $wheres = []
    ): array {
        $expr = $this->periodExpression($dateColumn, $this->coarse($granularity));

        $query = DB::table($table)->whereBetween($dateColumn, $this->bounds($from, $to, $datetime));
        $this->applyWheres($query, $table, $wheres);
        $this->notTrashed($query, $table);

        $rows = $query->selectRaw("{$expr} as k, {$aggregate} as v")->groupBy('k')->pluck('v', 'k');

        $totals = [];
        foreach ($rows as $raw => $value) {
            $bucket = $this->mapKey((string) $raw, $granularity);
            if ($bucket === '') {
                continue;
            }
            $totals[$bucket] = ($totals[$bucket] ?? 0.0) + (float) $value;
        }

        [$keys, $labels] = $this->bucketKeys($from, $to, $granularity);

        return [$labels, array_map(fn ($k) => round($totals[$k] ?? 0.0, 2), $keys)];
    }

    /**
     * Single aggregate value for a range.
     *
     * @param  array<string, mixed>  $wheres
     */
    protected function scalar(
        string $table,
        string $dateColumn,
        bool $datetime,
        string $aggregate,
        Carbon $from,
        Carbon $to,
        array $wheres = []
    ): float {
        $query = DB::table($table)->whereBetween($dateColumn, $this->bounds($from, $to, $datetime));
        $this->applyWheres($query, $table, $wheres);
        $this->notTrashed($query, $table);

        return round((float) ($query->selectRaw("{$aggregate} as v")->value('v') ?? 0), 2);
    }

    /**
     * Distribution of rows across a column, ordered by volume.
     *
     * @param  array<string, mixed>  $wheres
     * @return array{0:list<string>,1:list<float>}
     */
    protected function distribution(
        string $table,
        string $groupColumn,
        string $aggregate,
        ?Carbon $from,
        ?Carbon $to,
        bool $datetime = false,
        ?string $dateColumn = null,
        array $wheres = [],
        int $limit = 8
    ): array {
        $query = DB::table($table);
        if ($from && $to && $dateColumn) {
            $query->whereBetween($dateColumn, $this->bounds($from, $to, $datetime));
        }
        $this->applyWheres($query, $table, $wheres);
        $this->notTrashed($query, $table);

        $rows = $query
            ->selectRaw("{$groupColumn} as k, {$aggregate} as v")
            ->whereNotNull($groupColumn)
            ->groupBy($groupColumn)
            ->orderByDesc('v')
            ->limit($limit)
            ->pluck('v', 'k');

        $labels = [];
        $values = [];
        foreach ($rows as $key => $value) {
            $labels[] = str_replace('_', ' ', ucfirst((string) $key));
            $values[] = round((float) $value, 2);
        }

        return [$labels, $values];
    }

    /**
     * Apply dataset filters, only where the schema supports the column so a
     * portfolio filter never silently zeroes an unrelated metric.
     *
     * @param  array<string, mixed>  $wheres
     */
    protected function applyWheres(\Illuminate\Database\Query\Builder $query, string $table, array $wheres, string $prefix = ''): void
    {
        foreach ($wheres as $column => $value) {
            if ($value === null || $value === '' || $value === 'all') {
                continue;
            }
            if (! $this->hasColumn($table, $column)) {
                continue;
            }
            $target = $prefix === '' ? $column : $prefix.'.'.$column;
            if (is_array($value)) {
                $query->whereIn($target, $value);
            } else {
                $query->where($target, $value);
            }
        }
    }

    /**
     * Shared portfolio filters (loan product + loan status) mapped to columns.
     *
     * @return array<string, mixed>
     */
    protected function portfolioWheres(array $f): array
    {
        return [
            'loan_product_id' => $f['category'],
            'status' => $f['status'],
        ];
    }

    protected function branchWhere(array $f): array
    {
        return $f['branch'] === 'all' ? [] : ['branch_id' => (int) $f['branch']];
    }

    /* ------------------------------------------------------------------ */
    /* Payload                                                             */
    /* ------------------------------------------------------------------ */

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
            'meta' => [
                'period' => $f['period'],
                'periodLabel' => self::PERIODS[$f['period']],
                'range' => $range['label'],
                'previousRange' => $range['previousLabel'],
                'granularity' => $granularity,
                'granularityLabel' => self::GRANULARITIES[$granularity],
                'compare' => $f['compare'],
                'filters' => [
                    'category' => $f['category'],
                    'status' => $f['status'],
                    'branch' => $f['branch'],
                    'from' => $f['from'],
                    'to' => $f['to'],
                ],
                'generatedAt' => now()->format('d M Y H:i'),
                'hasData' => $totalRecords > 0,
                'branchScoped' => $this->isBranchScoped(),
            ],
            'kpis' => $kpis,
            'charts' => $charts,
            'comparison' => $comparison,
            'activity' => $activity,
            'detail' => $detail,
            'filterOptions' => $this->filterOptions(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function kpis(array $f, array $range, string $granularity): array
    {
        $pw = $this->portfolioWheres($f);
        $bw = $this->branchWhere($f);

        $defs = [
            [
                'key' => 'members', 'label' => 'New members', 'unit' => 'number',
                'table' => 'members', 'date' => 'created_at', 'dt' => true, 'agg' => 'COUNT(*)',
                'wheres' => $bw,
            ],
            [
                'key' => 'deposits', 'label' => 'Savings deposited', 'unit' => 'money',
                'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'deposit'],
            ],
            [
                'key' => 'applications', 'label' => 'Loan applications', 'unit' => 'number',
                'table' => 'loans', 'date' => 'applied_on', 'dt' => false, 'agg' => 'COUNT(*)',
                'wheres' => array_merge($pw, $bw),
            ],
            [
                'key' => 'disbursed', 'label' => 'Loans disbursed', 'unit' => 'money',
                'table' => 'loans', 'date' => 'disbursed_on', 'dt' => false,
                'agg' => 'COALESCE(SUM(principal), 0)', 'wheres' => array_merge($pw, $bw),
            ],
            [
                'key' => 'repayments', 'label' => 'Repayments collected', 'unit' => 'money',
                'table' => 'loan_repayments', 'date' => 'paid_on', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => [],
            ],
            [
                'key' => 'shares', 'label' => 'Share capital purchased', 'unit' => 'money',
                'table' => 'share_transactions', 'date' => 'transacted_on', 'dt' => false,
                'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => [],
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

    protected function sparkGranularity(array $range): string
    {
        $days = $range['from']->copy()->startOfDay()->diffInDays($range['to']->copy()->startOfDay());

        return match (true) {
            $days <= 1 => 'hour',
            $days <= 31 => 'day',
            $days <= 180 => 'week',
            default => 'month',
        };
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function charts(array $f, array $range, string $granularity): array
    {
        $pw = $this->portfolioWheres($f);
        $bw = $this->branchWhere($f);

        $charts = [];

        // --- Main trend: money flows across the selected range -------------
        [$labels, $deposits] = $this->series('savings_transactions', 'value_date', false, 'COALESCE(SUM(amount), 0)', $range['from'], $range['to'], $granularity, ['type' => 'deposit']);
        [, $repayments] = $this->series('loan_repayments', 'paid_on', false, 'COALESCE(SUM(amount), 0)', $range['from'], $range['to'], $granularity);
        [, $disbursed] = $this->series('loans', 'disbursed_on', false, 'COALESCE(SUM(principal), 0)', $range['from'], $range['to'], $granularity, array_merge($pw, $bw));
        [, $applications] = $this->series('loans', 'applied_on', false, 'COUNT(*)', $range['from'], $range['to'], $granularity, array_merge($pw, $bw));

        $charts['trend'] = [
            'id' => 'trend',
            'type' => 'area',
            'title' => 'Portfolio & savings flow',
            'subtitle' => 'Deposits, repayments, disbursements and applications',
            'format' => 'money',
            'labels' => $labels,
            'drillDimension' => 'trend',
            'series' => [
                ['name' => 'Savings deposits', 'data' => $deposits, 'format' => 'money'],
                ['name' => 'Repayments', 'data' => $repayments, 'format' => 'money'],
                ['name' => 'Disbursements', 'data' => $disbursed, 'format' => 'money'],
                ['name' => 'Applications', 'data' => $applications, 'format' => 'number'],
            ],
        ];

        // --- Distributions -------------------------------------------------
        [$loanStatusLabels, $loanStatusValues] = $this->distribution('loans', 'status', 'COUNT(*)', null, null, false, null, [], 10);
        $charts['loan_status'] = [
            'id' => 'loan_status',
            'type' => 'donut',
            'title' => 'Loans by status',
            'subtitle' => 'All applications on record',
            'format' => 'number',
            'labels' => $loanStatusLabels,
            'values' => $loanStatusValues,
            'drillField' => 'status',
        ];

        [$memberStatusLabels, $memberStatusValues] = $this->distribution('members', 'status', 'COUNT(*)', null, null, false, null, [], 8);
        $charts['member_status'] = [
            'id' => 'member_status',
            'type' => 'donut',
            'title' => 'Members by status',
            'subtitle' => 'Whole membership register',
            'format' => 'number',
            'labels' => $memberStatusLabels,
            'values' => $memberStatusValues,
        ];

        [$productLabels, $productValues, $productMap] = $this->productPortfolio();
        $charts['portfolio_product'] = [
            'id' => 'portfolio_product',
            'type' => 'hbar',
            'title' => 'Outstanding portfolio by product',
            'subtitle' => 'Loan product distribution',
            'format' => 'money',
            'labels' => $productLabels,
            'values' => $productValues,
            'drillField' => 'category',
            'drillValueMap' => $productMap,
        ];

        [$parLabels, $parValues] = $this->distribution('loans', 'par_bucket', 'COALESCE(SUM(outstanding_balance), 0)', null, null, false, null, [], 8);
        $parLabels = array_map(fn ($l) => self::PAR_LABELS[strtolower($l)] ?? $l, $parLabels);
        $charts['par'] = [
            'id' => 'par',
            'type' => 'hbar',
            'title' => 'Portfolio at risk by ageing bucket',
            'subtitle' => 'Outstanding balance by arrears band',
            'format' => 'money',
            'labels' => $parLabels,
            'values' => $parValues,
        ];

        // --- Comparative: current vs previous period by branch -------------
        $charts['comparison_branch'] = $this->comparisonChart($f, $range);

        return $charts;
    }

    protected function comparisonChart(array $f, array $range): array
    {
        [$labels, $curMembers] = $this->branchMemberSeries($range['from'], $range['to']);
        [, $prevMembers] = $this->branchMemberSeries($range['prevFrom'], $range['prevTo']);

        return [
            'id' => 'comparison_branch',
            'type' => 'grouped',
            'title' => 'New members by branch — current vs previous period',
            'subtitle' => $range['label'].' against '.$range['previousLabel'],
            'format' => 'number',
            'labels' => $labels,
            'series' => [
                ['name' => 'Current period', 'data' => $curMembers, 'format' => 'number'],
                ['name' => 'Previous period', 'data' => $prevMembers, 'format' => 'number'],
            ],
        ];
    }

    /**
     * Outstanding balance grouped by loan product, with a name→id lookup.
     *
     * @return array{0:list<string>,1:list<float>,2:array<string,int>}
     */
    protected function productPortfolio(): array
    {
        $rows = DB::table('loans')
            ->join('loan_products', 'loan_products.id', '=', 'loans.loan_product_id')
            ->selectRaw('loan_products.name as name, loan_products.id as pid, COALESCE(SUM(loans.outstanding_balance), 0) as v')
            ->groupBy('loan_products.id', 'loan_products.name')
            ->orderByDesc('v')
            ->limit(8)
            ->get();

        $labels = [];
        $values = [];
        $map = [];
        foreach ($rows as $row) {
            $labels[] = (string) $row->name;
            $values[] = round((float) $row->v, 2);
            $map[(string) $row->name] = (int) $row->pid;
        }

        return [$labels, $values, $map];
    }

    /**
     * @return array{0:list<string>,1:list<float>}
     */
    protected function branchMemberSeries(Carbon $from, Carbon $to): array
    {
        $labels = [];
        $values = [];

        $rows = DB::table('branches')
            ->leftJoin('members', function ($join) use ($from, $to) {
                $join->on('members.branch_id', '=', 'branches.id')
                    ->whereNull('members.deleted_at')
                    ->whereBetween('members.created_at', [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()]);
            })
            ->selectRaw('branches.name as name, COUNT(members.id) as c')
            ->groupBy('branches.id', 'branches.name')
            ->orderByDesc('c')
            ->limit(6)
            ->get();

        foreach ($rows as $row) {
            $labels[] = (string) $row->name;
            $values[] = (float) $row->c;
        }

        return [$labels, $values];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, chart: array<string, mixed>}
     */
    protected function comparison(array $f, array $range): array
    {
        $metrics = [
            ['label' => 'New members', 'table' => 'members', 'date' => 'created_at', 'dt' => true, 'unit' => 'number', 'agg' => 'COUNT(*)', 'wheres' => $this->branchWhere($f)],
            ['label' => 'Savings deposited', 'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'deposit']],
            ['label' => 'Loan applications', 'table' => 'loans', 'date' => 'applied_on', 'dt' => false, 'unit' => 'number', 'agg' => 'COUNT(*)', 'wheres' => array_merge($this->portfolioWheres($f), $this->branchWhere($f))],
            ['label' => 'Loans disbursed', 'table' => 'loans', 'date' => 'disbursed_on', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(principal), 0)', 'wheres' => array_merge($this->portfolioWheres($f), $this->branchWhere($f))],
            ['label' => 'Repayments collected', 'table' => 'loan_repayments', 'date' => 'paid_on', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => []],
            ['label' => 'Share capital', 'table' => 'share_transactions', 'date' => 'transacted_on', 'dt' => false, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => []],
            ['label' => 'Cash collections', 'table' => 'cash_transactions', 'date' => 'transacted_at', 'dt' => true, 'unit' => 'money', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => array_merge(['direction' => 'in'], $this->branchWhere($f))],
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

        return [
            'rows' => $rows,
            'chart' => [
                'id' => 'comparison_metrics',
                'type' => 'grouped',
                'title' => 'Key metrics — current vs previous period',
                'subtitle' => $range['label'].' against '.$range['previousLabel'],
                'format' => 'number',
                'labels' => array_map(fn ($r) => $r['label'], $rows),
                'series' => [
                    ['name' => 'Current', 'data' => array_map(fn ($r) => $r['current'], $rows), 'format' => 'number'],
                    ['name' => 'Previous', 'data' => array_map(fn ($r) => $r['previous'], $rows), 'format' => 'number'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function activity(array $f, array $range, string $granularity): array
    {
        $gated = ! $this->canViewActivity();
        $activityGranularity = $granularity;

        [$labels, $counts] = $this->series('activity_logs', 'created_at', true, 'COUNT(*)', $range['from'], $range['to'], $activityGranularity);
        [$actionLabels, $actionValues] = $this->distribution('activity_logs', 'action', 'COUNT(*)', $range['from'], $range['to'], true, 'created_at', [], 6);

        $peakLabel = null;
        $peakValue = 0.0;
        foreach ($counts as $i => $value) {
            if ($value > $peakValue) {
                $peakValue = $value;
                $peakLabel = $labels[$i] ?? null;
            }
        }

        $users = [];
        if (! $gated) {
            $users = DB::table('activity_logs')
                ->join('users', 'users.id', '=', 'activity_logs.user_id')
                ->whereBetween('activity_logs.created_at', $this->bounds($range['from'], $range['to'], true))
                ->selectRaw('users.name as name, COUNT(*) as c')
                ->groupBy('users.id', 'users.name')
                ->orderByDesc('c')
                ->limit(5)
                ->get()
                ->map(fn ($r) => ['label' => (string) $r->name, 'value' => (int) $r->c])
                ->all();
        }

        $total = array_sum($counts);

        return [
            'gated' => $gated,
            'total' => $total,
            'peakLabel' => $peakLabel,
            'peakValue' => $peakValue,
            'chart' => [
                'id' => 'activity',
                'type' => 'bar',
                'title' => 'System activity over time',
                'subtitle' => 'Recorded audit events per '.$activityGranularity,
                'format' => 'number',
                'labels' => $labels,
                'series' => [
                    ['name' => 'Activities', 'data' => $counts, 'format' => 'number'],
                ],
            ],
            'actions' => [
                'labels' => $actionLabels,
                'values' => $actionValues,
            ],
            'users' => $users,
        ];
    }

    /**
     * @return array{columns: list<string>, rows: list<array<string, mixed>>}
     */
    protected function detail(array $f, array $range): array
    {
        $domains = [
            ['label' => 'Members', 'table' => 'members', 'date' => 'created_at', 'dt' => true, 'branch' => true,
                'done' => ['active'], 'pending' => ['pending', 'submitted'], 'failed' => ['suspended', 'exited']],
            ['label' => 'Loans', 'table' => 'loans', 'date' => 'applied_on', 'dt' => false, 'branch' => true, 'portfolio' => true,
                'done' => ['active', 'disbursed', 'closed'], 'pending' => ['submitted', 'under_review', 'recommended', 'approved'], 'failed' => ['rejected']],
            ['label' => 'Savings transactions', 'table' => 'savings_transactions', 'date' => 'value_date', 'dt' => false, 'branch' => false,
                'done' => ['posted'], 'pending' => ['pending'], 'failed' => ['reversed', 'failed']],
            ['label' => 'Loan repayments', 'table' => 'loan_repayments', 'date' => 'paid_on', 'dt' => false, 'branch' => false,
                'done' => ['posted', 'paid'], 'pending' => ['pending'], 'failed' => ['reversed', 'failed']],
            ['label' => 'Share transactions', 'table' => 'share_transactions', 'date' => 'transacted_on', 'dt' => false, 'branch' => false,
                'done' => ['posted'], 'pending' => ['pending'], 'failed' => ['reversed']],
            ['label' => 'Cash transactions', 'table' => 'cash_transactions', 'date' => 'transacted_at', 'dt' => true, 'branch' => true,
                'done' => ['posted'], 'pending' => ['pending'], 'failed' => ['reversed']],
            ['label' => 'Journal entries', 'table' => 'journal_entries', 'date' => 'entry_date', 'dt' => false, 'branch' => false,
                'done' => ['posted'], 'pending' => ['draft', 'pending'], 'failed' => ['reversed']],
            ['label' => 'Service tickets', 'table' => 'tickets', 'date' => 'created_at', 'dt' => true, 'branch' => false,
                'done' => ['closed', 'resolved'], 'pending' => ['open', 'in_progress', 'pending'], 'failed' => ['rejected']],
            ['label' => 'Approvals', 'table' => 'approval_requests', 'date' => 'created_at', 'dt' => true, 'branch' => false,
                'done' => ['approved'], 'pending' => ['pending'], 'failed' => ['rejected']],
        ];

        $rows = [];
        $totals = [];

        foreach ($domains as $domain) {
            $base = [];
            if ($domain['branch'] ?? false) {
                $base = $this->branchWhere($f);
            }
            if ($domain['portfolio'] ?? false) {
                $base = array_merge($base, $this->portfolioWheres($f));
            }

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
    /* Drill-down                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Underlying records behind a single chart segment.
     *
     * @return array<string, mixed>
     */
    public function drill(string $dimension, string $value, array $input): array
    {
        $f = $this->normalise($input);
        $range = $this->range($f);
        $value = trim($value);

        return match ($dimension) {
            'category' => $this->drillProduct($value, $f, $range),
            'par' => $this->drillLoans('Loans by arrears bucket', $value, ['par_bucket' => $this->rawPar($value)], false, $f, $range),
            'member_status' => $this->drillMembers($value, $f),
            'trend' => $this->drillTrend($value, $f, $range),
            'activity' => $this->drillActivity($range),
            default => $this->drillLoans('Loans by status', $value, ['status' => $this->rawLoanStatus($value)], false, $f, $range),
        };
    }

    protected function rawLoanStatus(string $value): string
    {
        foreach (self::LOAN_STATUSES as $status) {
            if (strcasecmp(str_replace('_', ' ', $status), $value) === 0) {
                return $status;
            }
        }

        return strtolower(str_replace([' ', '-'], ['_', '_'], $value));
    }

    protected function rawPar(string $value): string
    {
        foreach (self::PAR_LABELS as $raw => $label) {
            if ($label === $value) {
                return $raw;
            }
        }

        return strtolower(str_replace(' ', '', $value));
    }

    protected function branchLabel(array $f): string
    {
        if ($f['branch'] === 'all') {
            return 'All branches';
        }

        $name = DB::table('branches')->where('id', (int) $f['branch'])->value('name');

        return $name ? 'Branch: '.$name : 'Branch #'.$f['branch'];
    }

    /**
     * @param  array<string, mixed>  $wheres
     * @return array<string, mixed>
     */
    protected function drillLoans(string $title, string $scope, array $wheres, bool $dated, array $f, array $range): array
    {
        $base = DB::table('loans')
            ->join('members', 'members.id', '=', 'loans.member_id')
            ->join('loan_products', 'loan_products.id', '=', 'loans.loan_product_id')
            ->leftJoin('branches', 'branches.id', '=', 'loans.branch_id');

        $this->applyWheres($base, 'loans', $wheres, 'loans');
        $this->applyWheres($base, 'loans', $this->branchWhere($f), 'loans');
        $this->notTrashed($base, 'loans');

        if ($dated) {
            $base->whereBetween('loans.applied_on', $this->bounds($range['from'], $range['to'], false));
        }

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(loans.principal), 0) as principal, COALESCE(SUM(loans.outstanding_balance), 0) as outstanding')
            ->first();

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('loans.loan_no as ref, members.member_no as member_no, members.first_name, members.middle_name, members.last_name, loan_products.name as product, loans.principal, loans.outstanding_balance, loans.status, loans.applied_on, branches.name as branch')
            ->orderByDesc('loans.applied_on')
            ->orderByDesc('loans.id')
            ->limit($limit)
            ->get();

        $count = (int) ($totals->c ?? 0);

        return [
            'title' => $title,
            'scope' => $scope,
            'subtitle' => ($dated ? $range['label'] : 'All applications on record').' · '.$this->branchLabel($f),
            'columns' => ['Loan no', 'Member', 'Product', 'Branch', 'Principal', 'Outstanding', 'Status', 'Applied'],
            'rows' => $rows->map(fn ($r) => [
                (string) $r->ref,
                trim($r->first_name.' '.($r->middle_name ?? '').' '.$r->last_name),
                (string) $r->product,
                (string) ($r->branch ?? '—'),
                money((float) $r->principal),
                money((float) $r->outstanding_balance),
                (string) $r->status,
                $r->applied_on ? Carbon::parse($r->applied_on)->format('d M Y') : '—',
            ])->all(),
            'statusColumn' => 6,
            'count' => $count,
            'shown' => $rows->count(),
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

    protected function drillProduct(string $name, array $f, array $range): array
    {
        [, , $map] = $this->productPortfolio();

        return $this->drillLoans('Loans by product', $name, ['loan_product_id' => $map[$name] ?? 0], false, $f, $range);
    }

    /**
     * @return array<string, mixed>
     */
    protected function drillMembers(string $status, array $f): array
    {
        $raw = strtolower(str_replace([' ', '-'], ['_', '_'], $status));

        $base = DB::table('members')
            ->leftJoin('branches', 'branches.id', '=', 'members.branch_id');

        $this->applyWheres($base, 'members', ['status' => $raw], 'members');
        $this->applyWheres($base, 'members', $this->branchWhere($f), 'members');
        $this->notTrashed($base, 'members');

        $count = (int) ((clone $base)->selectRaw('COUNT(*) as c')->first()->c ?? 0);

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('members.member_no as ref, members.first_name, members.middle_name, members.last_name, members.phone, members.status, members.joined_on, branches.name as branch')
            ->orderByDesc('members.created_at')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                (string) $r->ref,
                trim($r->first_name.' '.($r->middle_name ?? '').' '.$r->last_name),
                (string) ($r->phone ?? '—'),
                (string) ($r->branch ?? '—'),
                (string) $r->status,
                $r->joined_on ? Carbon::parse($r->joined_on)->format('d M Y') : '—',
            ])->all();

        return [
            'title' => 'Members by status',
            'scope' => $status,
            'subtitle' => 'Whole membership register · '.$this->branchLabel($f),
            'columns' => ['Member no', 'Name', 'Phone', 'Branch', 'Status', 'Joined'],
            'rows' => $rows,
            'statusColumn' => 4,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Members', 'value' => number_format($count)],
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

        $bw = $this->branchWhere($f);
        $portfolio = array_merge($this->portfolioWheres($f), $bw);

        $flows = [
            ['label' => 'Savings deposits', 'table' => 'savings_transactions', 'date' => 'value_date', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => ['type' => 'deposit']],
            ['label' => 'Repayments collected', 'table' => 'loan_repayments', 'date' => 'paid_on', 'agg' => 'COALESCE(SUM(amount), 0)', 'wheres' => []],
            ['label' => 'Loans disbursed', 'table' => 'loans', 'date' => 'disbursed_on', 'agg' => 'COALESCE(SUM(principal), 0)', 'wheres' => $portfolio],
            ['label' => 'Loan applications', 'table' => 'loans', 'date' => 'applied_on', 'agg' => 'COUNT(*)', 'wheres' => $portfolio],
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

    /**
     * @return array<string, mixed>
     */
    protected function drillActivity(array $range): array
    {
        $columns = ['When', 'User', 'Action', 'Details', 'IP'];

        if (! $this->canViewActivity()) {
            return [
                'title' => 'Audit activity',
                'scope' => 'Restricted',
                'subtitle' => $range['label'],
                'columns' => $columns,
                'rows' => [],
                'statusColumn' => null,
                'count' => 0,
                'shown' => 0,
                'capped' => false,
                'gated' => true,
                'summary' => [],
                'empty' => true,
            ];
        }

        $base = DB::table('activity_logs')
            ->leftJoin('users', 'users.id', '=', 'activity_logs.user_id')
            ->whereBetween('activity_logs.created_at', $this->bounds($range['from'], $range['to'], true));

        $count = (int) ((clone $base)->selectRaw('COUNT(*) as c')->first()->c ?? 0);

        $limit = 200;
        $rows = (clone $base)
            ->selectRaw('activity_logs.created_at as at, users.name as user, activity_logs.action as action, activity_logs.description as description, activity_logs.ip as ip')
            ->orderByDesc('activity_logs.created_at')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                $r->at ? Carbon::parse($r->at)->format('d M Y H:i') : '—',
                (string) ($r->user ?? 'System'),
                (string) $r->action,
                (string) ($r->description ?? '—'),
                (string) ($r->ip ?? '—'),
            ])->all();

        return [
            'title' => 'Audit activity',
            'scope' => 'Recorded events',
            'subtitle' => $range['label'],
            'columns' => $columns,
            'rows' => $rows,
            'statusColumn' => null,
            'count' => $count,
            'shown' => count($rows),
            'capped' => $count > $limit,
            'gated' => false,
            'summary' => [
                ['label' => 'Events', 'value' => number_format($count)],
            ],
            'empty' => $count === 0,
        ];
    }

    /**
     * Start/end bounds of one time-series bucket.
     *
     * @return array{0:Carbon,1:Carbon}
     */
    protected function bucketBounds(string $granularity, string $key): array
    {
        return match ($granularity) {
            'hour' => [Carbon::createFromFormat('Y-m-d H', $key)->startOfHour(), Carbon::createFromFormat('Y-m-d H', $key)->endOfHour()],
            'week' => [Carbon::parse($key)->startOfWeek(Carbon::MONDAY), Carbon::parse($key)->endOfWeek(Carbon::SUNDAY)],
            'month' => [Carbon::parse($key.'-01')->startOfMonth(), Carbon::parse($key.'-01')->endOfMonth()],
            'quarter' => [Carbon::parse($key.'-01')->startOfQuarter(), Carbon::parse($key.'-01')->endOfQuarter()],
            'year' => [Carbon::parse($key.'-01-01')->startOfYear(), Carbon::parse($key.'-01-01')->endOfYear()],
            default => [Carbon::parse($key)->startOfDay(), Carbon::parse($key)->endOfDay()],
        };
    }

    /**
     * @return array{categories: list<array{id:int,name:string}>, statuses: list<string>, branches: list<array{id:int,name:string}>}
     */
    protected function filterOptions(): array
    {
        $categories = DB::table('loan_products')->select('id', 'name')->orderBy('name')->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])->all();

        $branches = DB::table('branches')->select('id', 'name')->orderBy('name')->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])->all();

        // Branch users may only see their own branch.
        if ($this->isBranchScoped() && $this->user?->branch_id) {
            $branches = array_values(array_filter($branches, fn ($b) => $b['id'] === (int) $this->user->branch_id));
        }

        return [
            'categories' => $categories,
            'statuses' => self::LOAN_STATUSES,
            'branches' => $branches,
        ];
    }
}
