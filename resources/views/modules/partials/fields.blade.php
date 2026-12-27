{{-- Renders a declarative field list (form.fields / action.fields).
     Pass $fields and optionally $record to prefill values. --}}
@php $record = $record ?? null; @endphp
<div class="grid2">
    @foreach ($fields as $field)
        @php
            $ftype = $field['type'] ?? 'text';
            $wide = in_array($ftype, ['textarea'], true);
            $current = $record
                ? old($field['name'], data_get($record, $field['name']))
                : old($field['name'], $field['default'] ?? '');
        @endphp
        <div class="field" @if ($wide) style="grid-column:1/-1" @endif>
            <label for="f-{{ $field['name'] }}">{{ $field['label'] }}@if (! empty($field['required'])) <span class="req">*</span>@endif</label>
            @if ($ftype === 'select')
                @php $options = is_callable($field['options'] ?? null) ? ($field['options'])() : ($field['options'] ?? []); @endphp
                <select class="inp" id="f-{{ $field['name'] }}" name="{{ $field['name'] }}" @if (! empty($field['required'])) required @endif>
                    <option value="">— select —</option>
                    @foreach ($options as $optValue => $optLabel)
                        <option value="{{ $optValue }}" @selected((string) $current === (string) $optValue)>{{ $optLabel }}</option>
                    @endforeach
                </select>
            @elseif ($ftype === 'textarea')
                <textarea class="inp" id="f-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="3" @if (! empty($field['required'])) required @endif>{{ $current }}</textarea>
            @else
                <input class="inp" id="f-{{ $field['name'] }}" type="{{ $ftype === 'number' ? 'number' : ($ftype === 'email' ? 'email' : ($ftype === 'date' ? 'date' : 'text')) }}"
                    name="{{ $field['name'] }}" value="{{ $current }}" @if ($ftype === 'number') step="any" @endif @if (! empty($field['required'])) required @endif>
            @endif
            @error($field['name'])<div class="err">{{ $message }}</div>@enderror
        </div>
    @endforeach
</div>
