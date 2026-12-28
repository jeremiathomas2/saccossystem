@php
    /** @var \App\Models\User|\App\Models\Member $subject */
    $displayName = $name ?? ($subject instanceof \App\Models\Member ? $subject->full_name : $subject->name);
    $photoUrl = $url ?? ($subject instanceof \App\Models\Member ? $subject->photoUrl() : $subject->avatarUrl());
    $displayInitials = $initials ?? $subject->initials();
    $inputId = 'photo-'.strtolower(class_basename($subject)).'-'.$subject->getKey();
@endphp

<div class="av-upload" data-photo-upload>
    <x-avatar :url="$photoUrl" :name="$displayName" :initials="$displayInitials" size="xl" data-photo-preview data-name="{{ $displayName }}" />

    <div class="av-upload-body">
        <form method="POST" action="{{ $uploadUrl }}" enctype="multipart/form-data" data-photo-form>
            @csrf
            <label class="lb" for="{{ $inputId }}">Profile photograph</label>
            <div class="flex wrap" style="gap:8px;align-items:center;margin-top:4px">
                <input class="inp av-file" id="{{ $inputId }}" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo-input required>
                <button class="bt" type="submit"><x-icon name="up" />Upload photo</button>
            </div>
            <p class="sub" style="margin-top:6px">{{ $help ?? 'JPG, PNG or WebP up to 4 MB. Initials are shown until a photo is uploaded.' }}</p>
            @error('photo')<div class="err">{{ $message }}</div>@enderror
        </form>

        @if ($photoUrl && ! empty($removeUrl))
            <form method="POST" action="{{ $removeUrl }}" style="margin-top:8px">
                @csrf
                @method('DELETE')
                <button class="bt gh sm" type="submit"><x-icon name="x" />Remove photo</button>
            </form>
        @endif
    </div>
</div>
