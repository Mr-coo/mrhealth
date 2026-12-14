@props(['title' => ''])
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="bg-surface text-fg antialiased">
<a href="#konten" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-3 focus:text-on-primary">Lewati ke konten utama</a>

<div x-data="{ open: false }" @keydown.escape.window="open = false" class="min-h-screen md:flex">
    <aside class="border-b border-line bg-raised md:min-h-screen md:w-60 md:shrink-0 md:border-b-0 md:border-r">
        <div class="flex items-center justify-between px-4 py-3 md:block md:px-5 md:py-5">
            <a href="{{ route('dashboard') }}" class="rounded-sm text-xl font-semibold tracking-tight text-primary">MrHealth</a>
            <button type="button"
                    class="inline-flex min-h-11 items-center rounded-md border border-line px-3 text-sm font-medium hover:bg-sunken md:hidden"
                    aria-controls="navigasi-utama"
                    :aria-expanded="open.toString()"
                    aria-expanded="false"
                    @click="open = !open">
                Menu
            </button>
        </div>
        <nav id="navigasi-utama" aria-label="Navigasi utama" x-cloak class="px-2 pb-3 md:block md:pb-5" :class="open ? 'block' : 'hidden md:block'">
            @php($navItems = \App\Support\Navigation::itemsFor(auth()->user()))
            @php($activeRoute = \App\Support\Navigation::activeRoute($navItems))
            <ul class="space-y-1">
                @foreach ($navItems as $item)
                    @php($active = $item['route'] === $activeRoute)
                    <li>
                        <a href="{{ route($item['route']) }}"
                           @if ($active) aria-current="page" @endif
                           class="flex min-h-11 items-center rounded-md px-3 text-sm font-medium {{ $active ? 'bg-tint text-on-tint' : 'text-fg hover:bg-sunken' }}">
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </aside>

    <div class="min-w-0 flex-1">
        <header class="flex items-center justify-end gap-2 border-b border-line bg-raised px-4 py-2 md:px-8">
            <button type="button" data-theme-toggle
                    class="inline-flex min-h-11 items-center gap-1 rounded-md border border-line px-3 text-sm font-medium hover:bg-sunken">
                <span>Ganti tema:</span>
                <span class="dark:hidden">Terang</span>
                <span class="hidden dark:inline">Gelap</span>
            </button>
            <details class="relative" x-data @keydown.escape="$el.open = false" @click.outside="$el.open = false">
                <summary class="flex min-h-11 list-none items-center rounded-md border border-line px-3 text-sm font-medium hover:bg-sunken [&::-webkit-details-marker]:hidden">
                    {{ auth()->user()->name }}
                </summary>
                <div class="absolute right-0 z-20 mt-1 w-56 rounded-md border border-line bg-raised p-3 shadow-md">
                    <p class="break-words text-sm text-muted">{{ auth()->user()->email }}</p>
                    <p class="mb-3 mt-1 text-sm text-muted">Peran: {{ auth()->user()->getRoleNames()->join(', ') ?: 'tanpa peran' }}</p>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" class="w-full">Keluar</x-ui.button>
                    </form>
                </div>
            </details>
        </header>

        <main id="konten" class="px-4 py-6 md:px-8">
            {{ $slot }}
        </main>
    </div>
</div>
@livewireScripts
</body>
</html>
