@props([
    'url' => null,
    'name' => '',
    'initials' => null,
    'size' => null,
    'tag' => 'span',
])

@php
    $classes = 'av'.($url ? ' av-img' : '').($size ? ' av-'.$size : '');
    $merge = ['class' => $classes];
    if ($name !== '') {
        $merge['title'] = $name;
    }
@endphp

<{{ $tag }} {{ $attributes->merge($merge) }}>
    @if ($url)
        <img src="{{ $url }}" alt="{{ $name ?: 'Profile photo' }}">
    @else
        {{ $initials ?: initials($name) }}
    @endif
</{{ $tag }}>
