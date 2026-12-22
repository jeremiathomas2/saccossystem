<div id="flash" hidden>
    @if (session('status'))
        <span data-flash="{{ session('status') }}" data-flash-type="ok"></span>
    @endif
    @if (session('error'))
        <span data-flash="{{ session('error') }}" data-flash-type="err"></span>
    @endif
    @if ($errors->any())
        <span data-flash="{{ $errors->first() }}" data-flash-type="err"></span>
    @endif
</div>
