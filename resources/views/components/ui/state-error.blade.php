@props(['message' => 'Terjadi kesalahan saat memuat data.'])
<div role="alert" {{ $attributes->merge(['class' => 'rounded-md border border-danger bg-raised px-6 py-5 text-sm']) }}>
    <p class="font-semibold text-danger">Gagal memuat</p>
    <p class="mt-1">{{ $message }}</p>
    @if (! $slot->isEmpty())
        <div class="mt-3">{{ $slot }}</div>
    @endif
</div>
