@extends('layouts.app')

@section('content')
@php
    /** @var \Illuminate\Database\Eloquent\Model $record */
    $form = $def['form'];
    $heading = \App\Support\Modules::reference($def['columns'][0], $record);
@endphp

<div class="filterbar">
    <a class="bt gh" href="{{ route('modules.index', $key) }}">‹ Back to {{ $def['title'] }}</a>
</div>

@if ($errors->has('form'))
    <div class="alert er">{{ $errors->first('form') }}</div>
@endif

<div class="g" style="margin-top:14px">
    <div class="c s8">
        <h3>Edit {{ $form['title'] ?? 'record' }} <span class="more">{{ $heading }}</span></h3>
        <form method="POST" action="{{ route('modules.update', [$key, $record->getKey()]) }}" data-guard>
            @csrf
            @method('PUT')
            @include('modules.partials.fields', ['fields' => $form['fields'], 'record' => $record])
            <button class="bt" type="submit" style="margin-top:10px">Save changes</button>
        </form>
    </div>

    <div class="c s4">
        @if ($key === 'members' && $record instanceof \App\Models\Member)
            <h3>Profile photo</h3>
            @include('partials.photo-upload', [
                'subject' => $record,
                'uploadUrl' => route('members.photo', $record),
                'removeUrl' => route('members.photo.destroy', $record),
            ])
            <div class="sep" style="margin:16px 0"></div>
        @endif
        <h3>Record</h3>
        @foreach (array_slice($def['columns'], 0, 8) as $col)
            @php $raw = \App\Support\Modules::raw($col, $record); @endphp
            <div class="row">
                <div>
                    <div class="lb">{{ $col['label'] }}</div>
                    @if (($col['type'] ?? '') === 'avatar' && is_array($raw))
                        <span class="av-cell"><x-avatar :url="$raw['url'] ?? null" :name="$raw['name'] ?? ''" :initials="$raw['initials'] ?? null" size="sm" /><b>{{ $raw['name'] ?? '—' }}</b></span>
                    @else
                        <b>{{ \App\Support\Modules::value($col, $record) }}</b>
                    @endif
                </div>
            </div>
        @endforeach
        <div class="row">
            <div>
                <div class="lb">Last updated</div>
                <b>{{ $record->updated_at?->format('d M Y H:i') ?? '—' }}</b>
            </div>
        </div>
    </div>
</div>
@endsection
