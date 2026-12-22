@extends('layouts.auth')

@section('content')
<div class="auth">
    <div class="panel" style="grid-template-columns:1fr;max-width:520px">
        <div class="form">
            <h2>Forgot password</h2>
            <p class="lb" style="margin-bottom:18px">Enter the email address on your staff record and we will send a password reset link.</p>

            @if (session('status'))
                <div class="alert ok">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert er">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="field">
                    <label for="email">Email address</label>
                    <input class="inp" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
                </div>
                <button class="bt" type="submit" style="width:100%;justify-content:center">Send reset link</button>
            </form>

            <p class="lb" style="margin-top:16px"><a href="{{ route('login') }}" style="color:var(--pr);font-weight:600">Back to sign in</a></p>
        </div>
    </div>
</div>
@endsection
