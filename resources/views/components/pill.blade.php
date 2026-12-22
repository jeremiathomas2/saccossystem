@props(['status' => null])

{{-- Status pill. Colour is derived from the business status via status_class(). --}}
@if (filled($status))
    <span {{ $attributes->class(['pill', 'p-'.status_class($status)]) }}>{{ $status }}</span>
@else
    <span class="muted">—</span>
@endif
