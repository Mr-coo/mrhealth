@props(['label' => 'Memuat data'])
<div role="status" aria-live="polite" {{ $attributes->merge(['class' => 'rounded-md border border-line bg-raised px-6 py-10 text-center text-sm text-muted']) }}>
    {{ $label }}...
</div>
