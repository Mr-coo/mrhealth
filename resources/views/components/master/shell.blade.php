@props(['active', 'title', 'description', 'rows', 'error', 'noun', 'showForm', 'q', 'searchLabel' => 'Cari'])
<div>
    <x-ui.page-header :title="$title" :description="$description">
        <x-ui.button wire:click="create">Tambah {{ $noun }}</x-ui.button>
    </x-ui.page-header>

    <nav aria-label="Data master" class="mb-4 flex flex-wrap gap-1">
        @foreach (['master.medicines' => 'Obat', 'master.services' => 'Tindakan', 'master.practitioners' => 'Dokter', 'master.polis' => 'Poli'] as $route => $label)
            @php($isActive = $route === $active)
            <a href="{{ route($route) }}" @if ($isActive) aria-current="page" @endif
               class="inline-flex min-h-11 items-center rounded-md px-4 text-sm font-medium {{ $isActive ? 'bg-tint text-on-tint' : 'text-fg hover:bg-sunken' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if (session('status'))
        <p role="status" class="mb-4 rounded-md border border-line bg-tint px-4 py-3 text-sm text-on-tint">{{ session('status') }}</p>
    @endif

    @if ($showForm)
        <form wire:submit="save" novalidate class="mb-6 max-w-2xl space-y-4 rounded-md border border-line bg-raised p-4">
            {{ $form }}
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Simpan</span>
                    <span wire:loading wire:target="save" hidden>Menyimpan</span>
                </x-ui.button>
                <x-ui.button variant="secondary" wire:click="cancel">Batal</x-ui.button>
            </div>
        </form>
    @endif

    <div class="mb-4 max-w-md">
        <x-ui.input :label="$searchLabel" name="q" type="search" wire:model.live.debounce.300ms="q" />
    </div>

    <div wire:loading.delay wire:target="q,gotoPage,nextPage,previousPage">
        <x-ui.state-loading />
    </div>

    <div wire:loading.remove wire:target="q,gotoPage,nextPage,previousPage">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($rows->isEmpty())
            <x-ui.state-empty :title="'Tidak ada '.$noun" :description="$q !== '' ? 'Tidak ada data yang cocok dengan pencarian.' : 'Belum ada data. Gunakan tombol Tambah untuk membuat yang pertama.'" />
        @else
            <x-ui.table :caption="'Daftar '.$noun">
                {{ $slot }}
            </x-ui.table>
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
    </div>
</div>
