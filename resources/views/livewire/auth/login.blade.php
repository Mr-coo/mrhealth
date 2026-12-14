<div>
    <h1 class="mb-1 text-2xl font-semibold">Masuk</h1>
    <p class="mb-6 text-sm text-muted">Sistem informasi klinik. Gunakan akun yang diberikan administrator.</p>

    <form wire:submit="login" class="space-y-4" novalidate>
        <x-ui.input label="Email" name="email" type="email" wire:model="email" autocomplete="username" autofocus />
        <x-ui.input label="Kata sandi" name="password" type="password" wire:model="password" autocomplete="current-password" />

        <label class="flex min-h-11 items-center gap-2 text-sm">
            <input type="checkbox" wire:model="remember" class="size-4 accent-brand-600">
            Ingat saya di perangkat ini
        </label>

        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login">Masuk</span>
            <span wire:loading wire:target="login" hidden>Memproses</span>
        </x-ui.button>
    </form>
</div>
