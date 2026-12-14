<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="bg-surface text-fg antialiased">
{{-- The exception message is never shown (for 403 it would be the permission library's English text). --}}
<main id="konten" class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center px-4 py-10">
    <p class="text-xl font-semibold tracking-tight text-primary">MrHealth</p>
    <p class="mt-6 text-sm font-medium text-muted">Kode {{ $code }}</p>
    <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $title }}</h1>
    <p class="mt-2 text-muted">{{ $message }}</p>
    <div class="mt-6">
        <x-ui.button :href="url('/')">Kembali ke beranda</x-ui.button>
    </div>
</main>
<footer class="mx-auto w-full max-w-md border-t border-line px-4 py-4 text-sm text-muted">MrHealth</footer>
</body>
</html>
