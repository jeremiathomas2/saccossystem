@props([
    'overline' => 'Welcome',
    'title' => 'Sign in',
    'text' => null,
    'wide' => false,
])

@php
    $inst = institution();
    $mark = collect(preg_split('/\s+/', (string) ($inst['short_name'] ?? 'SACCOS')))
        ->filter()
        ->map(fn (string $word) => strtoupper(substr($word, 0, 1)))
        ->take(2)
        ->implode('') ?: 'SC';
@endphp

<main class="axs">
    <aside class="axs-brand">
        <span class="axs-orb axs-orb-a" aria-hidden="true"></span>
        <span class="axs-orb axs-orb-b" aria-hidden="true"></span>

        <div class="axs-brandhead">
            <div class="axs-mark">{{ $mark }}</div>
            <div>
                <div class="axs-brandname">{{ $inst['short_name'] ?? 'SACCOS' }}</div>
                <div class="axs-brandsub">MEMBER &amp; STAFF PORTAL</div>
            </div>
        </div>

        <div class="axs-copy">
            <div class="axs-pill">● &nbsp; Your financial growth partner</div>
            <h1>Grow your savings.<br><span>Strengthen your cooperative.</span></h1>
            <p>A secure digital space to manage your membership, savings, shares and loans — with your cooperative, every step of the way.</p>
            <div class="axs-growth">
                <strong>One community. Shared progress.</strong>
                <small>Empowering members and teams to build a stronger financial future.</small>
            </div>

            <div class="axs-institution">
                <div><strong>{{ $inst['name'] ?? $inst['short_name'] ?? 'SACCOS' }}</strong></div>
                @if (! empty($inst['registration_no']))
                    <div>Reg. {{ $inst['registration_no'] }}</div>
                @endif
                @php($addressLine = implode(', ', array_filter([$inst['address'] ?? null, $inst['district'] ?? null, $inst['region'] ?? null])))
                @if ($addressLine !== '')
                    <div>{{ $addressLine }}</div>
                @endif
                @if (! empty($inst['email']) || ! empty($inst['phone']))
                    <div>{{ implode(' · ', array_filter([$inst['email'] ?? null, $inst['phone'] ?? null])) }}</div>
                @endif
            </div>
        </div>

        <div class="axs-foot">
            <span>© <span class="axs-year">{{ date('Y') }}</span> {{ $inst['short_name'] ?? 'SACCOS' }}. All rights reserved.</span>
            <span>Secure cooperative portal</span>
        </div>
    </aside>

    <section class="axs-panel">
        <div class="axs-card{{ $wide ? ' axs-wide' : '' }}">

            <div class="axs-mobilebrand">
                <div class="axs-mark">{{ $mark }}</div>
                <div>
                    <div class="axs-brandname">{{ $inst['short_name'] ?? 'SACCOS' }}</div>
                    <div class="axs-brandsub">MEMBER &amp; STAFF PORTAL</div>
                </div>
            </div>

            <header class="axs-welcome">
                <div class="axs-overline">{{ $overline }}</div>
                <h2>{{ $title }}</h2>
                @if ($text)
                    <p>{{ $text }}</p>
                @endif
            </header>

            {{ $slot }}

            <footer class="axs-legal">
                By continuing, you agree to {{ $inst['short_name'] ?? 'the cooperative' }}'s applicable terms and privacy policy.<br>
                Need help? Contact {{ $inst['phone'] ?? 'the SACCOS office' }} · {{ $inst['email'] ?? '' }}<br>
                © <span class="axs-year">{{ date('Y') }}</span> {{ $inst['short_name'] ?? 'SACCOS' }}
            </footer>

        </div>
    </section>
</main>
