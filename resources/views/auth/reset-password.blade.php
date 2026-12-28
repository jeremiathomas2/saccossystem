@extends('layouts.auth')

@section('title', 'Reset password')

@section('content')
<x-auth-shell
    overline="Account recovery"
    title="Choose a new password"
    text="Your new password must be at least {{ config('saccos.security.password_min_length') }} characters.">

    @if ($errors->any())
        <div class="axs-msg error show" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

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
                       value="{{ old('email', $email) }}" autocomplete="email" required>
            </div>
        </div>

        <div class="axs-field">
            <div class="axs-fieldhead">
                <label for="axsPassword">New password</label>
            </div>
            <div class="axs-wrap">
                <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <rect x="4.5" y="10" width="15" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                </svg>
                <input class="axs-input" id="axsPassword" name="password" type="password"
                       autocomplete="new-password" required>
                <button class="axs-eye" type="button" data-eye="axsPassword" aria-label="Show password">Show</button>
            </div>
        </div>

        <div class="axs-field">
            <div class="axs-fieldhead">
                <label for="axsPasswordConfirm">Confirm password</label>
            </div>
            <div class="axs-wrap">
                <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <rect x="4.5" y="10" width="15" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                </svg>
                <input class="axs-input" id="axsPasswordConfirm" name="password_confirmation" type="password"
                       autocomplete="new-password" required>
                <button class="axs-eye" type="button" data-eye="axsPasswordConfirm" aria-label="Show password">Show</button>
            </div>
        </div>

        <button class="axs-submit" type="submit">
            <span>Reset password</span>
            <span class="axs-arrow" aria-hidden="true">→</span>
            <span class="axs-spinner" aria-hidden="true"></span>
        </button>
    </form>

    <div class="axs-divider">REMEMBERED IT?</div>
    <div class="axs-help"><a href="{{ route('login') }}">Back to sign in</a></div>

</x-auth-shell>
@endsection

@push('scripts')
<script>
(() => {
    'use strict';
    document.querySelectorAll('[data-eye]').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.eye);
            if (!input) return;
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            btn.textContent = reveal ? 'Hide' : 'Show';
            btn.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + 'password');
        });
    });
})();
</script>
@endpush
