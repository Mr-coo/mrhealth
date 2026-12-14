@props(['label', 'name', 'hint' => null])
@php
    $id = $attributes->get('id', 'f-'.$name);
    $error = $errors->first($name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div>
    <label for="{{ $id }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($error) aria-invalid="true" @endif
            {{ $attributes->except('id')->merge(['class' => 'min-h-11 w-full rounded-md border bg-raised px-3 text-fg disabled:bg-sunken '.($error ? 'border-danger' : 'border-line')]) }}>
        {{ $slot }}
    </select>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-sm text-muted">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm font-medium text-danger">{{ $error }}</p>
    @endif
</div>
