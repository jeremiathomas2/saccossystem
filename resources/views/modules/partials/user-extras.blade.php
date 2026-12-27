@php
    $locked = \App\Models\User::where('locked_until', '>', now())->count();
    $mfaEnabled = \App\Models\User::where('two_factor_enabled', true)->count();
    $total = max(1, \App\Models\User::count());
    $failedLogins = \App\Models\LoginHistory::where('status', 'failed')->where('logged_in_at', '>=', now()->subDays(7))->count();
    $recentLogins = \App\Models\LoginHistory::where('status', 'success')->where('logged_in_at', '>=', now()->subDay())->count();
@endphp

<div class="c s6">
    <h3>Account security</h3>
    <div class="row"><div><div class="lb">Locked accounts</div><b>{{ number_format($locked) }}</b></div></div>
    <div class="row"><div><div class="lb">MFA adoption</div><b>{{ number_format($mfaEnabled) }} of {{ number_format($total) }} <span class="muted">({{ pct($mfaEnabled / $total * 100, 0) }})</span></b></div></div>
    <div class="row"><div><div class="lb">Failed logins · 7 days</div><b>{{ number_format($failedLogins) }}</b></div></div>
    <div class="row"><div><div class="lb">Successful logins · 24 hours</div><b>{{ number_format($recentLogins) }}</b></div></div>
</div>

<div class="c s6">
    <h3>Password hygiene</h3>
    @php
        $mustChange = \App\Models\User::where('must_change_password', true)->count();
        $stalePasswords = \App\Models\User::where(fn ($q) => $q->whereNull('password_changed_at')->orWhere('password_changed_at', '<', now()->subDays((int) config('saccos.security.password_expiry_days', 90))))->count();
    @endphp
    <div class="row"><div><div class="lb">Pending password change</div><b>{{ number_format($mustChange) }}</b></div></div>
    <div class="row"><div><div class="lb">Passwords older than {{ config('saccos.security.password_expiry_days', 90) }} days</div><b>{{ number_format($stalePasswords) }}</b></div></div>
    <p class="sub" style="margin-top:10px">Temporary passwords force a change at next sign-in. Suspended accounts cannot authenticate.</p>
</div>
