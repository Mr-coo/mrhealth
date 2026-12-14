@props(['label', 'name', 'hint' => null, 'rows' => 4])
@php
    $id = $attributes->get('id', 'f-'.$name);
    $error = $errors->first($name);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div>
    <label for="{{ $id }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}"
              @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
              @if ($error) aria-invalid="true" @endif
              {{ $attributes->except('id')->merge(['class' => 'w-full rounded-md border bg-raised px-3 py-2 text-fg placeholder:text-muted disabled:bg-sunken '.($error ? 'border-danger' : 'border-line')]) }}>{{ $slot }}</textarea>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-sm text-muted">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm font-medium text-danger">{{ $error }}</p>
    @endif
</div>
