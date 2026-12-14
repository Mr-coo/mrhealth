@props(['caption' => null])
<div class="relative overflow-x-auto rounded-md border border-line bg-raised" tabindex="0" role="region" @if ($caption) aria-label="{{ $caption }}" @endif>
    <table {{ $attributes->merge(['class' => 'w-full text-left text-sm tabular-nums']) }}>
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif
        {{ $slot }}
    </table>
</div>
