@extends('layouts.auth')

@section('title', 'Member application')

@section('content')
<x-auth-shell wide
    overline="Membership application"
    title="Become a member"
    text="Complete the application below. Our team will verify your details and contact you once your membership is approved.">

    @if (session('status'))
        <div class="axs-msg ok show" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->has('form'))
        <div class="axs-msg error show" role="alert">{{ $errors->first('form') }}</div>
    @endif
    @if ($errors->any() && ! $errors->has('form'))
        <div class="axs-msg error show" role="alert">Please review the highlighted fields and try again.</div>
    @endif

    <form id="regForm" method="POST" action="{{ route('application.store') }}" enctype="multipart/form-data" novalidate>
        @csrf
        @include('member.partials.registration-fields', [
            'branches' => $branches,
            'requireBranch' => false,
            'showChannel' => false,
        ])

        <div class="wz-nav">
            <button class="bt gh" type="button" data-wz-prev disabled>‹ Back</button>
            <span class="wz-count" data-wz-count>Step 1 of 6</span>
            <button class="bt" type="button" data-wz-next>Continue ›</button>
            <button class="bt" type="submit" data-wz-submit hidden>
                Submit application
            </button>
        </div>
    </form>

    <div class="axs-help" style="text-align:center;margin-top:14px">
        Already a member? <a href="{{ route('login') }}">Sign in</a>
    </div>
</x-auth-shell>
@endsection
