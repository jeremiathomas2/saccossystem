@props([
    'label' => null,
    'value' => null,
    'hint' => null,
    'highlight' => false,
])

{{-- KPI / metric card. Highlighted cards use the brand-gradient accent. --}}
<div {{ $attributes->class(['c', 's3', 'kpi', 'h' => (bool) $highlight]) }}>
    <div class="lb">{{ $label }}</div>
    <div class="k">{{ $value ?? $slot }}</div>
    @if (filled($hint))
        <span class="dl {{ $highlight ? '' : 'flat' }}">{{ $hint }}</span>
    @endif
</div>
