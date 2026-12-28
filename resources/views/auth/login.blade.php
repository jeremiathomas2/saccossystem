@extends('layouts.auth')

@section('content')
@php($defaultRole = old('account_type', 'staff'))

<x-auth-shell
    overline="Welcome to {{ institution('short_name') }}"
    title="Sign in to your account"
    text="Choose your access type, then enter your registered credentials to continue.">

    <div class="axs-switch" id="axsSwitch" role="group" aria-label="Account type" data-active="{{ $defaultRole === 'member' ? 'member' : 'staff' }}">
        <span class="axs-switch-thumb" aria-hidden="true"></span>
        <button type="button" data-role="member" aria-pressed="{{ $defaultRole === 'member' ? 'true' : 'false' }}">Member access</button>
        <button type="button" data-role="staff" aria-pressed="{{ $defaultRole === 'staff' ? 'true' : 'false' }}">Staff access</button>
    </div>

    @if (session('status'))
        <div class="axs-msg ok show" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="axs-msg error show" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="axsLoginForm" method="POST" action="{{ route('login.attempt') }}" novalidate>
        @csrf
        <input type="hidden" name="account_type" id="axsAccountType" value="{{ $defaultRole === 'member' ? 'member' : 'staff' }}">

        <div class="axs-fields" id="axsFields">

            <div class="axs-field">
                <div class="axs-fieldhead">
                    <label id="axsIdLabel" for="axsIdentity">{{ $defaultRole === 'member' ? 'Member number' : 'Username' }}</label>
                </div>
                <div class="axs-wrap">
                    <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="8" r="3.5" stroke="currentColor" stroke-width="1.7"/>
                        <path d="M5 20c.5-3.4 3.2-5.3 7-5.3s6.5 1.9 7 5.3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                    <input class="axs-input" id="axsIdentity"
                           name="{{ $defaultRole === 'member' ? 'member_no' : 'username' }}"
                           type="text"
                           value="{{ old($defaultRole === 'member' ? 'member_no' : 'username') }}"
                           autocomplete="{{ $defaultRole === 'member' ? 'off' : 'username' }}"
                           autocapitalize="{{ $defaultRole === 'member' ? 'characters' : 'off' }}"
                           spellcheck="false"
                           placeholder="{{ $defaultRole === 'member' ? 'e.g. SC-00001' : 'Enter your staff username' }}"
                           required autofocus>
                </div>
            </div>

            <div class="axs-field">
                <div class="axs-fieldhead">
                    <label id="axsSecretLabel" for="axsSecret">{{ $defaultRole === 'member' ? 'PIN' : 'Password' }}</label>
                    <a class="axs-textbtn" id="axsForgot" href="{{ $defaultRole === 'member' ? route('account.activate') : route('password.request') }}">
                        {{ $defaultRole === 'member' ? 'Forgot PIN?' : 'Forgot password?' }}
                    </a>
                </div>
                <div class="axs-wrap">
                    <svg class="axs-ico" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="4.5" y="10" width="15" height="10" rx="2" stroke="currentColor" stroke-width="1.7"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
                    </svg>
                    <input class="axs-input" id="axsSecret"
                           name="{{ $defaultRole === 'member' ? 'pin' : 'password' }}"
                           type="password"
                           value="{{ $defaultRole === 'member' ? '' : old('password') }}"
                           autocomplete="{{ $defaultRole === 'member' ? 'off' : 'current-password' }}"
                           {{ $defaultRole === 'member' ? 'inputmode="numeric" maxlength="8"' : '' }}
                           placeholder="{{ $defaultRole === 'member' ? 'Enter your 4–8 digit PIN' : 'Enter your password' }}"
                           required>
                    <button class="axs-eye" type="button" id="axsEye" aria-label="Show password">Show</button>
                </div>
            </div>

            <p class="axs-hint" id="axsHint">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/>
                    <path d="M12 11v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                    <circle cx="12" cy="7.6" r="1.1" fill="currentColor"/>
                </svg>
                <span id="axsHintText">{{ $defaultRole === 'member'
                    ? 'Use the member number on your membership card and the PIN you set when you activated your account.'
                    : 'Use your assigned staff username and password. Your dashboard is selected automatically from your role.' }}</span>
            </p>

        </div>

        <div class="axs-options">
            <label class="axs-remember"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Remember me</label>
            <span style="font-size:11px;color:var(--mu)">Protected sign in</span>
        </div>

        <button class="axs-submit" type="submit" id="axsSubmit">
            <span id="axsSubmitText">{{ $defaultRole === 'member' ? 'Sign in as member' : 'Sign in as staff' }}</span>
            <span class="axs-arrow" aria-hidden="true">→</span>
            <span class="axs-spinner" aria-hidden="true"></span>
        </button>
    </form>

    <div class="axs-secure">✓ &nbsp; Your account and personal information are protected.</div>

    @if (! empty($demoAccounts))
        <details class="axs-demo" id="axsDemo" @if($defaultRole === 'member') hidden @endif>
            <summary>Development demo accounts</summary>
            <div class="axs-demo-body">
                <p class="lb" style="margin:8px 0">Password for every account: <b>{{ $demoPassword }}</b></p>
                <div class="tw" style="max-height:240px;overflow:auto">
                    <table>
                        <thead><tr><th>Role</th><th>Username</th><th>Dashboard</th></tr></thead>
                        <tbody>
                            @foreach ($demoAccounts as $account)
                                <tr>
                                    <td>{{ $account['role'] }}</td>
                                    <td><button type="button" class="axs-fill" data-fill="{{ $account['username'] }}">{{ $account['username'] }}</button></td>
                                    <td class="muted">{{ $account['dashboard'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
    @endif

    <div class="axs-divider">NEED ASSISTANCE?</div>
    <div class="axs-help">Having trouble signing in? <a href="{{ route('account.activate') }}">Activate your account</a> or contact the SACCOS office.</div>

</x-auth-shell>
@endsection

@push('scripts')
<script>
(() => {
    'use strict';

    const ROLES = {
        member: {
            idLabel: 'Member number',
            idName: 'member_no',
            idPlaceholder: 'e.g. SC-00001',
            idAutocomplete: 'off',
            idCapitalize: 'characters',
            secretLabel: 'PIN',
            secretName: 'pin',
            secretPlaceholder: 'Enter your 4–8 digit PIN',
            secretAutocomplete: 'off',
            numeric: true,
            forgotHref: @json(route('account.activate')),
            forgotText: 'Forgot PIN?',
            hint: 'Use the member number on your membership card and the PIN you set when you activated your account.',
            submitLabel: 'Sign in as member',
            secretLabelLc: 'pin'
        },
        staff: {
            idLabel: 'Username',
            idName: 'username',
            idPlaceholder: 'Enter your staff username',
            idAutocomplete: 'username',
            idCapitalize: 'off',
            secretLabel: 'Password',
            secretName: 'password',
            secretPlaceholder: 'Enter your password',
            secretAutocomplete: 'current-password',
            numeric: false,
            forgotHref: @json(route('password.request')),
            forgotText: 'Forgot password?',
            hint: 'Use your assigned staff username and password. Your dashboard is selected automatically from your role.',
            submitLabel: 'Sign in as staff',
            secretLabelLc: 'password'
        }
    };

    const switchEl   = document.getElementById('axsSwitch');
    const buttons    = [...document.querySelectorAll('[data-role]')];
    const typeInput  = document.getElementById('axsAccountType');
    const identity   = document.getElementById('axsIdentity');
    const identityLbl= document.getElementById('axsIdLabel');
    const secret     = document.getElementById('axsSecret');
    const secretLbl  = document.getElementById('axsSecretLabel');
    const forgot     = document.getElementById('axsForgot');
    const eye        = document.getElementById('axsEye');
    const submit     = document.getElementById('axsSubmit');
    const submitText = document.getElementById('axsSubmitText');
    const fields     = document.getElementById('axsFields');
    const form       = document.getElementById('axsLoginForm');
    const hintText   = document.getElementById('axsHintText');
    const demoBox    = document.getElementById('axsDemo');

    function currentRole() {
        return typeInput.value === 'member' ? 'member' : 'staff';
    }

    function applyRole(role, { animate = true } = {}) {
        const cfg = ROLES[role];

        typeInput.value = role;
        switchEl.dataset.active = role;
        buttons.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.role === role)));

        identityLbl.textContent = cfg.idLabel;
        identity.name = cfg.idName;
        identity.placeholder = cfg.idPlaceholder;
        identity.setAttribute('autocomplete', cfg.idAutocomplete);
        identity.setAttribute('autocapitalize', cfg.idCapitalize);

        secretLbl.textContent = cfg.secretLabel;
        secret.name = cfg.secretName;
        secret.placeholder = cfg.secretPlaceholder;
        secret.setAttribute('autocomplete', cfg.secretAutocomplete);

        if (cfg.numeric) {
            secret.setAttribute('inputmode', 'numeric');
            secret.setAttribute('maxlength', '8');
        } else {
            secret.removeAttribute('inputmode');
            secret.removeAttribute('maxlength');
        }

        secret.value = '';
        secret.type = 'password';
        eye.textContent = 'Show';
        eye.setAttribute('aria-label', 'Show ' + cfg.secretLabelLc);

        forgot.textContent = cfg.forgotText;
        forgot.setAttribute('href', cfg.forgotHref);
        hintText.textContent = cfg.hint;
        submitText.textContent = cfg.submitLabel;
        submit.classList.remove('loading');

        if (demoBox) demoBox.hidden = role !== 'staff';

        if (animate) {
            fields.classList.remove('swap');
            void fields.offsetWidth;
            fields.classList.add('swap');
        }
    }

    buttons.forEach(btn => {
        btn.addEventListener('click', () => {
            const role = btn.dataset.role;
            if (role === currentRole()) return;
            applyRole(role);
            identity.focus({ preventScroll: true });
        });
    });

    eye.addEventListener('click', () => {
        const reveal = secret.type === 'password';
        secret.type = reveal ? 'text' : 'password';
        eye.textContent = reveal ? 'Hide' : 'Show';
        eye.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + ROLES[currentRole()].secretLabelLc);
        secret.focus({ preventScroll: true });
    });

    secret.addEventListener('input', () => {
        if (!ROLES[currentRole()].numeric) return;
        const cleaned = secret.value.replace(/\D/g, '').slice(0, 8);
        if (cleaned !== secret.value) secret.value = cleaned;
    });

    // Fill demo username buttons
    document.querySelectorAll('[data-fill]').forEach(btn => {
        btn.addEventListener('click', () => {
            identity.value = btn.dataset.fill;
            secret.value = @json($demoPassword ?? '');
            secret.focus({ preventScroll: true });
        });
    });

    let submitting = false;

    function fail(text, field) {
        const msg = document.querySelector('.axs-msg.error.show') || (() => {
            const el = document.createElement('div');
            el.className = 'axs-msg error';
            el.setAttribute('role', 'alert');
            form.parentNode.insertBefore(el, form);
            return el;
        })();
        msg.classList.add('show');
        msg.textContent = text;
        form.classList.remove('axs-shake');
        void form.offsetWidth;
        form.classList.add('axs-shake');
        field.focus({ preventScroll: true });
    }

    form.addEventListener('animationend', () => form.classList.remove('axs-shake'));

    form.addEventListener('submit', e => {
        const role = currentRole();
        const cfg = ROLES[role];
        const idValue = identity.value.trim();
        const secretValue = secret.value.trim();

        if (!idValue) {
            e.preventDefault();
            fail('Enter your ' + cfg.idLabel.toLowerCase() + ' to continue.', identity);
            return;
        }

        if (!secretValue) {
            e.preventDefault();
            fail('Enter your ' + cfg.secretLabel.toLowerCase() + ' to continue.', secret);
            return;
        }

        if (cfg.numeric && !/^\d{4,8}$/.test(secretValue)) {
            e.preventDefault();
            fail('Your PIN must be 4 to 8 digits.', secret);
            return;
        }

        if (submitting) { e.preventDefault(); return; }
        submitting = true;
        submit.classList.add('loading');
        submit.setAttribute('aria-busy', 'true');
        submitText.textContent = 'Signing in…';
    });

    applyRole(typeInput.value === 'member' ? 'member' : 'staff', { animate: false });
})();
</script>
@endpush
