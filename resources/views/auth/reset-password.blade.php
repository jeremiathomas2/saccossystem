@extends('layouts.auth')

@section('content')
<div class="auth">
    <div class="panel" style="grid-template-columns:1fr;max-width:520px">
        <div class="form">
            <h2>Reset password</h2>
            <p class="lb" style="margin-bottom:18px">Choose a new password of at least {{ config('saccos.security.password_min_length') }} characters.</p>

            @if ($errors->any())
                <div class="alert er">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('password.store') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="field">
                    <label for="email">Email address</label>
                    <input class="inp" id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required>
                </div>
                <div class="field">
                    <label for="password">New password</label>
                    <div class="pw">
                        <input class="inp" id="password" name="password" type="password" autocomplete="new-password" required>
                        <button class="tg" type="button" data-pw="password" aria-label="Show password"><svg viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg></button>
                    </div>
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirm password</label>
                    <input class="inp" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
                <button class="bt" type="submit" style="width:100%;justify-content:center">Reset password</button>
            </form>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('[data-pw]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.pw);
        if (i) { i.type = i.type === 'password' ? 'text' : 'password'; }
    });
});
</script>
@endsection
