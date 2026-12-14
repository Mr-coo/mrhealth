@props(['variant' => 'primary', 'type' => 'button', 'href' => null])
@php
    $base = 'inline-flex min-h-11 items-center justify-center rounded-md px-4 text-sm font-medium transition-colors disabled:opacity-60 disabled:cursor-not-allowed';
    $variants = [
        'primary' => 'bg-primary text-on-primary hover:bg-primary-hover',
        'secondary' => 'border border-line bg-raised text-fg hover:bg-sunken',
        'danger' => 'bg-danger text-on-danger hover:bg-danger-hover',
    ];
    $classes = $base.' '.($variants[$variant] ?? $variants['primary']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
