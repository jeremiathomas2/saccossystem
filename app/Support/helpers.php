<?php

use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\SoftDeletes;

if (! function_exists('money')) {
    /**
     * Format an amount using the configured currency (default TZS).
     */
    function money(mixed $value, ?string $currency = null): string
    {
        $currency ??= setting('currency', 'TZS');
        $amount = (float) $value;

        return $currency.' '.number_format($amount, 2);
    }
}

if (! function_exists('money_short')) {
    /**
     * Compact money formatting for KPI cards (millions / billions).
     */
    function money_short(mixed $value, ?string $currency = null): string
    {
        $currency ??= setting('currency', 'TZS');
        $amount = (float) $value;

        if (abs($amount) >= 1_000_000_000) {
            return $currency.' '.number_format($amount / 1_000_000_000, 2).'B';
        }
        if (abs($amount) >= 1_000_000) {
            return $currency.' '.number_format($amount / 1_000_000, 1).'M';
        }
        if (abs($amount) >= 1_000) {
            return $currency.' '.number_format($amount / 1_000, 0).'K';
        }

        return $currency.' '.number_format($amount, 0);
    }
}

if (! function_exists('pct')) {
    function pct(mixed $value, int $decimals = 1): string
    {
        return number_format((float) $value, $decimals).'%';
    }
}

if (! function_exists('initials')) {
    function initials(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return 'NA';
        }
        $parts = preg_split('/\s+/', $name);
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }
}

if (! function_exists('status_class')) {
    /**
     * Map a business status to a pill colour token: ok | wa | er | in.
     */
    function status_class(?string $status): string
    {
        $s = strtolower(trim((string) $status));

        $ok = ['active', 'verified', 'approved', 'completed', 'posted', 'paid', 'reconciled', 'healthy',
            'ready', 'closed', 'resolved', 'signed', 'live', 'reviewed', 'cleared', 'on track', 'minuted',
            'received', 'in use', 'success', 'present', 'implemented', 'disbursed', 'settled', 'current'];
        $wa = ['pending', 'in progress', 'open', 'under review', 'under valuation', 'investigating',
            'mitigating', 'monitored', 'at risk', 'watch', 'dormant', 'scheduled', 'pending review',
            'below minimum', 'matured', 'on leave', 'expiring', 'locked', 'submitted', 'pending payroll',
            'partial', 'in arrears', 'draft', 'recommended', 'returned', 'submitted for review'];
        $er = ['failed', 'overdue', 'suspended', 'rejected', 'disposed', 'escalated', 'defaulted',
            'written off', 'cancelled', 'inactive', 'terminated', 'absent', 'lost'];

        if (in_array($s, $ok, true)) {
            return 'ok';
        }
        if (in_array($s, $wa, true)) {
            return 'wa';
        }
        if (in_array($s, $er, true)) {
            return 'er';
        }

        return 'in';
    }
}

if (! function_exists('reference')) {
    /**
     * Generate the next human reference for a table column, e.g. SC-000481.
     */
    function reference(string $modelClass, string $column, string $prefix, int $pad = 6): string
    {
        $query = $modelClass::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query->withTrashed();
        }

        $last = $query->orderByDesc('id')->value($column);

        $next = 1;
        if ($last && preg_match('/(\d+)$/', (string) $last, $m)) {
            $next = (int) $m[1] + 1;
        }

        return $prefix.'-'.str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
    }
}

if (! function_exists('setting')) {
    /**
     * Read a system setting with a fallback and small in-request cache.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        static $cache = null;

        try {
            if ($cache === null) {
                $cache = SystemSetting::query()->pluck('value', 'key')->all();
            }
        } catch (Throwable) {
            return $default;
        }

        return $cache[$key] ?? $default;
    }
}

if (! function_exists('institution')) {
    /**
     * Resolved institution profile (config defaults + saved overrides).
     * Pass a key for a single value, or nothing for the full array.
     */
    function institution(?string $key = null, mixed $default = null): mixed
    {
        try {
            $profile = Organization::profile();
        } catch (Throwable) {
            $profile = config('saccos.institution', []);
        }

        if ($key === null) {
            return $profile;
        }

        return $profile[$key] ?? $default;
    }
}

if (! function_exists('nav_active')) {
    function nav_active(array|string $patterns): bool
    {
        return request()->routeIs(...(array) $patterns);
    }
}

if (! function_exists('growth_badge')) {
    /**
     * Return [direction, label] for a period-on-period comparison.
     */
    function growth_badge(float $current, float $previous): array
    {
        if ($previous == 0.0) {
            return $current > 0 ? ['up', 'new'] : ['flat', '0%'];
        }
        $change = (($current - $previous) / abs($previous)) * 100;
        if (abs($change) < 0.05) {
            return ['flat', '0%'];
        }

        return [$change > 0 ? 'up' : 'dn', number_format(abs($change), 1).'%'];
    }
}
