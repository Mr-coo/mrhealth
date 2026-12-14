@props(['active', 'title', 'description'])
@php
    $tabs = ['integration.overview' => 'Ringkasan', 'integration.logs' => 'Log API', 'integration.satusehat' => 'Sinkronisasi SatuSehat'];
@endphp
<div>
    <x-ui.page-header :title="$title" :description="$description" />

    <nav aria-label="Integrasi" class="mb-4 flex flex-wrap gap-1">
        @foreach ($tabs as $route => $label)
            @php($isActive = $route === $active)
            <a href="{{ route($route) }}" @if ($isActive) aria-current="page" @endif
               class="inline-flex min-h-11 items-center rounded-md px-4 text-sm font-medium {{ $isActive ? 'bg-tint text-on-tint' : 'text-fg hover:bg-sunken' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if (session('status'))
        <p role="status" class="mb-4 rounded-md border border-line bg-tint px-4 py-3 text-sm text-on-tint">{{ session('status') }}</p>
    @endif

    {{ $slot }}
</div>
