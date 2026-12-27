@props(['id', 'title' => null])

{{-- Slide-in drawer. Toggle by adding the `on` class (see resources/js/app.js). --}}
<aside class="dr" id="{{ $id }}" role="dialog" aria-modal="true" aria-label="{{ $title }}" tabindex="-1">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:14px">
        <h3 style="font-size:16px;font-weight:800">{{ $title }}</h3>
        <button class="btnicon" type="button" data-close aria-label="Close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
    </div>
    {{ $slot }}
</aside>
