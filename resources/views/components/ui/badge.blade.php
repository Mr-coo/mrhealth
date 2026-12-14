@props(['tone' => 'neutral'])
@php
    $tones = [
        'neutral' => 'bg-sunken text-fg border-line',
        'teal' => 'bg-tint text-on-tint border-transparent',
        'danger' => 'bg-raised text-danger border-danger',
        'amber' => 'bg-warn-fill text-warn-text border-transparent',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-sm border px-2 py-0.5 text-xs font-medium '.($tones[$tone] ?? $tones['neutral'])]) }}>{{ $slot }}</span>
