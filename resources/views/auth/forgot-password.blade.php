@extends('layouts.auth')

@section('title', 'Forgot password')

@section('content')
<x-auth-shell
    overline="Account recovery"
    title="Forgot your password?"
    text="Enter the email address on your staff record and we will send you a password reset link.">

    @if (session('status'))
        <div class="axs-msg ok show" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="axs-msg error show" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div class="axs-field">
            <div class="axs-fieldhead">
                <label for="axsEmail">Email address</label>
            </div>
            <div class="axs-wrap">
                <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <rect x="3" y="5.5" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.7"/>
                    <path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <input class="axs-input" id="axsEmail" name="email" type="email"
                       value="{{ old('email') }}" autocomplete="email" placeholder="you@example.com" required autofocus>
            </div>
        </div>

        <button class="axs-submit" type="submit">
            <span>Send reset link</span>
            <span class="axs-arrow" aria-hidden="true">→</span>
            <span class="axs-spinner" aria-hidden="true"></span>
        </button>
    </form>

    <div class="axs-divider">REMEMBERED IT?</div>
    <div class="axs-help"><a href="{{ route('login') }}">Back to sign in</a></div>

</x-auth-shell>
@endsection
