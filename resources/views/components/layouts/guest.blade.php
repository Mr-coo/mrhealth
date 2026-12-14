@props(['title' => ''])
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="bg-surface text-fg antialiased">
<a href="#konten" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-3 focus:text-on-primary">Lewati ke konten utama</a>
<header class="flex items-center justify-between px-4 py-3 md:px-8">
    <span class="text-xl font-semibold tracking-tight text-primary">MrHealth</span>
    <button type="button" data-theme-toggle aria-label="Ganti tema" aria-pressed="false"
            class="inline-flex min-h-11 items-center gap-1 rounded-md border border-line px-3 text-sm font-medium hover:bg-sunken">
        <span>Tema:</span>
        <span class="dark:hidden">Terang</span>
        <span class="hidden dark:inline">Gelap</span>
    </button>
</header>
<main id="konten" class="mx-auto w-full max-w-sm px-4 py-10">
    {{ $slot }}
</main>
@livewireScripts
</body>
</html>
