@props(['title', 'description' => null])
<div {{ $attributes->merge(['class' => 'rounded-md border border-dashed border-line bg-raised px-6 py-10 text-center']) }}>
    <p class="text-base font-semibold">{{ $title }}</p>
    @if ($description)
        <p class="mx-auto mt-1 max-w-prose text-sm text-muted">{{ $description }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-4 flex justify-center">{{ $slot }}</div>
    @endif
</div>
