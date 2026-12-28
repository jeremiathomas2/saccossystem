@extends('layouts.auth')

@section('title', 'Activate account')

@section('content')
<x-auth-shell
    overline="Member activation"
    title="Activate your account"
    text="Enter your member number and the phone number registered on your membership record, then choose a PIN to sign in.">

    @if ($errors->any())
        <div class="axs-msg error show" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('account.activate.store') }}" id="axsActivateForm" novalidate>
        @csrf

        <div class="axs-fields">

            <div class="axs-field">
                <div class="axs-fieldhead">
                    <label for="axsMemberNo">Member number</label>
                </div>
                <div class="axs-wrap">
                    <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="8" r="3.5" stroke="currentColor" stroke-width="1.7"/>
                        <path d="M5 20c.5-3.4 3.2-5.3 7-5.3s6.5 1.9 7 5.3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                    <input class="axs-input" id="axsMemberNo" name="member_no" type="text"
                           value="{{ old('member_no') }}" autocomplete="off" autocapitalize="characters"
                           spellcheck="false" placeholder="e.g. SC-00001" required autofocus>
                </div>
            </div>

            <div class="axs-field">
                <div class="axs-fieldhead">
                    <label for="axsPhone">Registered phone number</label>
                </div>
                <div class="axs-wrap">
                    <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M5 4h4l2 5-2.5 1.5a12 12 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <input class="axs-input" id="axsPhone" name="phone" type="tel"
                           value="{{ old('phone') }}" autocomplete="tel" placeholder="e.g. +255 7XX XXX XXX"
                           required>
                </div>
            </div>

            <div class="axs-field">
                <div class="axs-fieldhead">
                    <label for="axsPin">Choose a PIN</label>
                </div>
                <div class="axs-wrap">
                    <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="4.5" y="10" width="15" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                    <input class="axs-input" id="axsPin" name="pin" type="password"
                           inputmode="numeric" maxlength="8" autocomplete="off"
                           placeholder="4–8 digits" required>
                    <button class="axs-eye" type="button" data-eye="axsPin" aria-label="Show PIN">Show</button>
                </div>
            </div>

            <div class="axs-field">
                <div class="axs-fieldhead">
                    <label for="axsPinConfirm">Confirm PIN</label>
                </div>
                <div class="axs-wrap">
                    <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="4.5" y="10" width="15" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                    <input class="axs-input" id="axsPinConfirm" name="pin_confirmation" type="password"
                           inputmode="numeric" maxlength="8" autocomplete="off"
                           placeholder="Repeat your PIN" required>
                    <button class="axs-eye" type="button" data-eye="axsPinConfirm" aria-label="Show PIN">Show</button>
                </div>
            </div>

        </div>

        <button class="axs-submit" type="submit" id="axsActivateSubmit">
            <span id="axsActivateText">Activate account</span>
            <span class="axs-arrow" aria-hidden="true">→</span>
            <span class="axs-spinner" aria-hidden="true"></span>
        </button>
    </form>

    <div class="axs-secure">✓ &nbsp; Your PIN is stored securely and only you can see it.</div>

    <div class="axs-divider">ALREADY ACTIVATED?</div>
    <div class="axs-help"><a href="{{ route('login') }}">Sign in with your member number and PIN</a></div>

</x-auth-shell>
@endsection

@push('scripts')
<script>
(() => {
    'use strict';

    const form = document.getElementById('axsActivateForm');

    document.querySelectorAll('[data-eye]').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.eye);
            if (!input) return;
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            btn.textContent = reveal ? 'Hide' : 'Show';
            btn.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + 'PIN');
        });
    });

    ['axsPin', 'axsPinConfirm'].forEach(id => {
        const input = document.getElementById(id);
        input.addEventListener('input', () => {
            const cleaned = input.value.replace(/\D/g, '').slice(0, 8);
            if (cleaned !== input.value) input.value = cleaned;
        });
    });

    let submitting = false;

    form.addEventListener('submit', e => {
        const memberNo = document.getElementById('axsMemberNo').value.trim();
        const phone = document.getElementById('axsPhone').value.trim();
        const pin = document.getElementById('axsPin').value.trim();
        const pin2 = document.getElementById('axsPinConfirm').value.trim();

        if (!memberNo || !phone || !pin || !pin2) {
            e.preventDefault();
            const msg = document.querySelector('.axs-msg.error.show') || (() => {
                const el = document.createElement('div');
                el.className = 'axs-msg error';
                el.setAttribute('role', 'alert');
                form.parentNode.insertBefore(el, form);
                return el;
            })();
            msg.classList.add('show');
            msg.textContent = 'Please complete all fields to activate your account.';
            form.classList.remove('axs-shake');
            void form.offsetWidth;
            form.classList.add('axs-shake');
            return;
        }

        if (!/^\d{4,8}$/.test(pin)) {
            e.preventDefault();
            const msg = document.querySelector('.axs-msg.error.show') || (() => {
                const el = document.createElement('div');
                el.className = 'axs-msg error';
                el.setAttribute('role', 'alert');
                form.parentNode.insertBefore(el, form);
                return el;
            })();
            msg.classList.add('show');
            msg.textContent = 'Your PIN must be 4 to 8 digits.';
            return;
        }

        if (pin !== pin2) {
            e.preventDefault();
            const msg = document.querySelector('.axs-msg.error.show') || (() => {
                const el = document.createElement('div');
                el.className = 'axs-msg error';
                el.setAttribute('role', 'alert');
                form.parentNode.insertBefore(el, form);
                return el;
            })();
            msg.classList.add('show');
            msg.textContent = 'The PINs do not match. Please try again.';
            return;
        }

        if (submitting) { e.preventDefault(); return; }
        submitting = true;

        const submit = document.getElementById('axsActivateSubmit');
        const text = document.getElementById('axsActivateText');
        submit.classList.add('loading');
        submit.setAttribute('aria-busy', 'true');
        text.textContent = 'Activating…';
    });
})();
</script>
@endpush
