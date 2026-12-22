@extends('layouts.auth')

@section('content')
<div class="auth">
    <div class="panel">
        <div class="promo">
            <div class="logo">S</div>
            <h2 style="color:#fff">{{ $institution['name'] }}</h2>
            <p style="opacity:.85">Savings and Credit Cooperative Society Management Information System — unified staff access for membership, credit, finance, operations and assurance.</p>
            <div class="mt6" style="opacity:.8;font-size:13px">
                <div>Registration No. {{ $institution['registration_no'] }}</div>
                <div>{{ $institution['address'] }}, {{ $institution['district'] }}, {{ $institution['region'] }}</div>
                <div>{{ $institution['email'] }} · {{ $institution['phone'] }}</div>
            </div>
            <div class="sp" style="flex:1"></div>
            <p style="opacity:.7;font-size:12px">All activity is logged for audit purposes. Session timeout applies after a period of inactivity.</p>
        </div>
        <div class="form">
            <h2>Sign in</h2>
            <p class="lb" style="margin-bottom:18px">Use your staff username and password. Your dashboard is selected automatically from your role.</p>

            @if (session('status'))
                <div class="alert ok">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert er">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}">
                @csrf
                <div class="field">
                    <label for="username">Username</label>
                    <input class="inp @error('username') bad @enderror" id="username" name="username" value="{{ old('username') }}" autocomplete="username" autofocus required>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <div class="pw">
                        <input class="inp @error('password') bad @enderror" id="password" name="password" type="password" autocomplete="current-password" required>
                        <button class="tg" type="button" data-pw="password" aria-label="Show password"><svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg></button>
                    </div>
                </div>
                <div class="field" style="display:flex;justify-content:space-between;align-items:center">
                    <label class="inlinecheck" style="margin:0"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Remember me</label>
                    <a href="{{ route('password.request') }}" style="font-size:12.5px;font-weight:600;color:var(--pr)">Forgot password?</a>
                </div>
                <button class="bt" type="submit" style="width:100%;justify-content:center">Sign in</button>
            </form>

            @if (! empty($demoAccounts))
                <details class="mt6" style="margin-top:18px">
                    <summary style="cursor:pointer;font-weight:700;font-size:13px">Development demo accounts</summary>
                    <p class="lb" style="margin:8px 0">Password for every account: <b>{{ $demoPassword }}</b></p>
                    <div class="tw" style="max-height:240px;overflow:auto">
                        <table>
                            <thead><tr><th>Role</th><th>Username</th><th>Dashboard</th></tr></thead>
                            <tbody>
                                @foreach ($demoAccounts as $account)
                                    <tr>
                                        <td>{{ $account['role'] }}</td>
                                        <td><button type="button" class="linkish" data-fill="{{ $account['username'] }}" style="color:var(--pr);font-weight:700">{{ $account['username'] }}</button></td>
                                        <td class="muted">{{ $account['dashboard'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </div>
    </div>
</div>
<script>
document.querySelectorAll('[data-fill]').forEach(function (b) {
    b.addEventListener('click', function () {
        var u = document.getElementById('username');
        if (u) { u.value = b.dataset.fill; u.focus(); }
    });
});
document.querySelectorAll('[data-pw]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.pw);
        if (i) { i.type = i.type === 'password' ? 'text' : 'password'; }
    });
});
</script>
@endsection
