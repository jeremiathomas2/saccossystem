{{--
    Member portal analytics & data visualisation.

    Rendered inside the member dashboard from the payload produced by
    App\Services\MemberAnalyticsService. Every figure covers only the
    authenticated member's own records; charts hydrate via charts.js.
--}}
@php
    $meta = $analytics['meta'] ?? [];
    $kpis = $analytics['kpis'] ?? [];
    $charts = $analytics['charts'] ?? [];
    $comparison = $analytics['comparison'] ?? ['rows' => [], 'chart' => null];
    $activity = $analytics['activity'] ?? [];
    $detail = $analytics['detail'] ?? ['columns' => [], 'rows' => []];
    $filters = $meta['filters'] ?? [];
    $query = request()->query();
    $comparing = ! empty($meta['compare']);

    $activityActions = ! empty($activity['actions']['labels']) ? [
        'id' => 'activity_actions',
        'type' => 'donut',
        'title' => 'Transactions by channel',
        'format' => 'number',
        'drillField' => 'channel',
        'labels' => $activity['actions']['labels'],
        'values' => $activity['actions']['values'],
    ] : null;
@endphp

<div id="an"
     data-drill="{{ route('member.analytics.drill') }}"
     data-currency="{{ config('saccos.currency') }}">

    {{-- 1. Analytics header + filter toolbar --}}
    <div class="g" style="margin-top:14px">
        <div class="c s12">
            <div class="chead">
                <div style="min-width:0">
                    <h3 style="margin-bottom:2px">My analytics</h3>
                    <div class="sub">
                        {{ $meta['periodLabel'] ?? 'Last 30 days' }} · {{ $meta['range'] ?? '' }}
                        · {{ $meta['granularityLabel'] ?? '' }} buckets
                        @if ($comparing) · compared with {{ $meta['previousRange'] ?? '' }} @endif
                    </div>
                </div>
                <div class="an-head-actions">
                    <span class="pill p-ok">Live data</span>
                    <a class="bt gh sm" href="{{ route('member.analytics.export', $query) }}"><x-icon name="dl" />Export CSV</a>
                    <a class="bt gh sm" href="{{ route('member.analytics.print', $query) }}" target="_blank" rel="noopener"><x-icon name="print" />Print</a>
                </div>
            </div>

            <form id="an-form" class="filterbar" method="GET" action="{{ route('member.dashboard') }}">
                <select class="inp" name="period" aria-label="Reporting period">
                    @foreach (\App\Services\AnalyticsService::PERIODS as $value => $label)
                        <option value="{{ $value }}" @selected(($meta['period'] ?? '30d') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select class="inp" name="granularity" aria-label="Time granularity">
                    @foreach (\App\Services\AnalyticsService::GRANULARITIES as $value => $label)
                        <option value="{{ $value }}" @selected(($meta['granularity'] ?? 'auto') === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <label class="flex" style="gap:6px;font-size:12.5px;font-weight:600;color:var(--mu)">
                    <input type="checkbox" name="compare" value="1" @checked($comparing)>
                    Compare previous period
                </label>

                <div class="flex wrap" data-an-range @if (($meta['period'] ?? '') !== 'custom') hidden @endif>
                    <input class="inp" type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date">
                    <input class="inp" type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date">
                </div>

                <button class="bt sm" type="submit"><x-icon name="ref" />Refresh</button>

                <span class="an-presets" role="group" aria-label="Quick period controls">
                    <button class="bt gh sm" type="button" data-an-reset>Reset</button>
                    @foreach (['today' => 'Today', '7d' => '7 days', '30d' => '30 days', 'this_month' => 'This month', 'this_year' => 'This year'] as $preset => $label)
                        <button class="bt gh sm" type="button" data-an-preset="{{ $preset }}">{{ $label }}</button>
                    @endforeach
                </span>
            </form>
        </div>
    </div>

    @unless ($meta['hasData'] ?? false)
        <div class="alert wa" style="margin-top:14px">
            No activity falls inside the selected period. Adjust the filters above to widen the range.
        </div>
    @endunless

    {{-- 2. KPI overview --}}
    @if (! empty($kpis))
        <h3 class="an-sec">KPI overview</h3>
        <div class="g" style="margin-top:10px">
            @foreach ($kpis as $kpi)
                <div class="c s4 ank">
                    <div class="chead">
                        <div class="lb">{{ $kpi['label'] }}</div>
                        @if ($comparing && filled($kpi['change']))
                            <span class="dl {{ $kpi['direction'] }}">{{ $kpi['change'] }}</span>
                        @endif
                    </div>
                    <div class="k">{{ $kpi['display'] }}</div>
                    <div class="an-kpi-foot">
                        <span class="an-spark" data-spark="{{ json_encode($kpi['spark'] ?? []) }}"></span>
                        <span class="sub">
                            @if ($comparing)
                                prev {{ $kpi['previousDisplay'] }}
                            @else
                                {{ $meta['range'] ?? '' }}
                            @endif
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- 3. Main trend --}}
    @if (! empty($charts['trend']))
        <div class="g" style="margin-top:14px">
            <div class="c s12">
                <div class="chead">
                    <div>
                        <h3 style="margin-bottom:0">{{ $charts['trend']['title'] }}</h3>
                        <div class="sub">{{ $charts['trend']['subtitle'] }}</div>
                    </div>
                    <span class="more">Click any point to see the underlying flows</span>
                </div>
                <div class="an-chart" data-chart="{{ json_encode($charts['trend']) }}"></div>
            </div>
        </div>
    @endif

    {{-- 4. Distributions --}}
    @php $distributions = array_filter(['savings_type', 'loan_status', 'share_type', 'ticket_status'], fn ($k) => ! empty($charts[$k])); @endphp
    @if ($distributions)
        <div class="g" style="margin-top:14px">
            @foreach ($distributions as $key)
                <div class="c s6">
                    <div class="chead">
                        <div>
                            <h3 style="margin-bottom:0">{{ $charts[$key]['title'] }}</h3>
                            <div class="sub">{{ $charts[$key]['subtitle'] }}</div>
                        </div>
                    </div>
                    <div class="an-chart" data-chart="{{ json_encode($charts[$key]) }}"></div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- 5. Comparative analysis --}}
    @if (! empty($comparison['rows']))
        <div class="g" style="margin-top:14px">
            @if (! empty($comparison['chart']))
                <div class="c s8">
                    <div class="chead">
                        <div>
                            <h3 style="margin-bottom:0">{{ $comparison['chart']['title'] }}</h3>
                            <div class="sub">{{ $comparison['chart']['subtitle'] }}</div>
                        </div>
                    </div>
                    <div class="an-chart" data-chart="{{ json_encode($comparison['chart']) }}"></div>
                </div>
            @endif

            <div class="c {{ ! empty($comparison['chart']) ? 's4' : 's12' }}">
                <h3>Period-on-period change</h3>
                @foreach ($comparison['rows'] as $row)
                    <div class="row">
                        <div style="min-width:0">
                            <b>{{ $row['label'] }}</b>
                            <div class="lb">{{ $row['currentDisplay'] }} vs {{ $row['previousDisplay'] }}</div>
                        </div>
                        <div class="r"><span class="dl {{ $row['direction'] }}">{{ $row['change'] }}</span></div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- 6. Activity insights --}}
    @if (! empty($activity['chart']))
        <div class="g" style="margin-top:14px">
            <div class="c s8">
                <div class="chead">
                    <div>
                        <h3 style="margin-bottom:0">{{ $activity['chart']['title'] }}</h3>
                        <div class="sub">
                            {{ $activity['chart']['subtitle'] }}
                            @if (filled($activity['peakLabel'] ?? null))
                                · peak {{ $activity['peakLabel'] }} ({{ number_format($activity['peakValue']) }})
                            @endif
                        </div>
                    </div>
                    <span class="more">{{ number_format($activity['total'] ?? 0) }} transactions</span>
                </div>
                <div class="an-chart" data-chart="{{ json_encode($activity['chart']) }}"></div>
            </div>

            <div class="c s4">
                <h3>Transactions by channel</h3>
                @if ($activityActions)
                    <div class="an-chart an-chart-sm" data-chart="{{ json_encode($activityActions) }}"></div>
                @else
                    <div class="empty"><p>No recorded activity in this period.</p></div>
                @endif
            </div>
        </div>
    @endif

    {{-- 7. Detailed analytics --}}
    @if (! empty($detail['rows']))
        <div class="g" style="margin-top:14px">
            <div class="c s12">
                <div class="chead">
                    <div>
                        <h3 style="margin-bottom:0">Detailed analytics</h3>
                        <div class="sub">Record volumes and completion across your accounts for {{ $meta['range'] ?? '' }}</div>
                    </div>
                    <input class="inp" id="an-detail-q" type="search" placeholder="Search domains…" aria-label="Search domains" style="max-width:220px">
                </div>
                <div class="tw" data-table data-search="an-detail-q">
                    <table>
                        <thead>
                            <tr>
                                <th data-sort>Domain</th>
                                <th data-sort>Records</th>
                                <th data-sort>Completed</th>
                                <th data-sort>Pending</th>
                                <th data-sort>Failed</th>
                                <th data-sort>Share</th>
                                <th data-sort>Completion</th>
                                <th data-sort>Growth</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($detail['rows'] as $row)
                                <tr>
                                    <td><b>{{ $row['label'] }}</b></td>
                                    <td>{{ number_format($row['total']) }}</td>
                                    <td>{{ number_format($row['completed']) }}</td>
                                    <td>{{ number_format($row['pending']) }}</td>
                                    <td>{{ number_format($row['failed']) }}</td>
                                    <td>{{ $row['share'] }}%</td>
                                    <td>{{ $row['completion'] }}%</td>
                                    <td>
                                        @if (filled($row['growth']))
                                            <span class="dl {{ $row['growthDirection'] }}">{{ $row['growth'] }}</span>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="sub" style="margin-top:10px">
                    Generation time {{ $meta['generatedAt'] ?? now()->format('d M Y H:i') }} · figures cover {{ $meta['range'] ?? '' }}.
                </p>
            </div>
        </div>
    @endif
</div>
