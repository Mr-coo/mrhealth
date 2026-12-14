@props(['label', 'name', 'type' => 'text', 'hint' => null])
@php
    $id = $attributes->get('id', 'f-'.$name);
    $error = $errors->first($name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div>
    <label for="{{ $id }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           @if ($error) aria-invalid="true" @endif
           {{ $attributes->except('id')->merge(['class' => 'min-h-11 w-full rounded-md border bg-raised px-3 text-fg placeholder:text-muted disabled:bg-sunken '.($error ? 'border-danger' : 'border-line')]) }}>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-sm text-muted">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm font-medium text-danger">{{ $error }}</p>
    @endif
</div>
