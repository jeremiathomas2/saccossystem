@extends('layouts.app')

@section('content')
@php $showChannel = true; @endphp

<div class="filterbar">
    <a class="bt gh" href="{{ route('modules.index', 'members') }}">‹ Back to Members</a>
</div>

@if ($errors->has('form'))
    <div class="alert er" style="margin-top:14px">{{ $errors->first('form') }}</div>
@endif

<div class="c s12" style="margin-top:14px">
    <div class="chead">
        <div>
            <h3>Member registration</h3>
            <div class="more">Staff-assisted application — a membership number is generated automatically and the application enters verification.</div>
        </div>
    </div>

    <form id="regForm" method="POST" action="{{ route('members.register.store') }}" enctype="multipart/form-data" data-guard novalidate>
        @csrf
        @include('member.partials.registration-fields', [
            'branches' => $branches,
            'requireBranch' => true,
            'showChannel' => $showChannel,
        ])

        <div class="wz-nav">
            <button class="bt gh" type="button" data-wz-prev disabled>‹ Back</button>
            <span class="wz-count" data-wz-count>Step 1 of 6</span>
            <button class="bt" type="button" data-wz-next>Continue ›</button>
            <button class="bt" type="submit" data-wz-submit hidden>
                <x-icon name="ck" />Submit application
            </button>
        </div>
    </form>
</div>
@endsection
