@php
    $scrollTo = $scrollTo ?? 'body';
    $scroll = $scrollTo !== false ? "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()" : '';
    $name = $paginator->getPageName();
    $base = 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border px-3 text-sm font-medium';
    $idle = $base.' border-line bg-raised text-fg hover:bg-sunken';
    $off = $base.' border-line bg-sunken text-muted cursor-not-allowed';
@endphp
{{-- Pagination in Bahasa Indonesia with app tokens; replaces Livewire's default Tailwind view. --}}
<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted">
                Menampilkan <span class="font-medium text-fg">{{ $paginator->firstItem() }}</span>
                sampai <span class="font-medium text-fg">{{ $paginator->lastItem() }}</span>
                dari <span class="font-medium text-fg">{{ $paginator->total() }}</span>
            </p>

            <div class="flex flex-wrap items-center gap-1">
                @if ($paginator->onFirstPage())
                    <span class="{{ $off }}" aria-disabled="true">Sebelumnya</span>
                @else
                    <button type="button" wire:click="previousPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="{{ $idle }}">Sebelumnya</button>
                @endif

                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="hidden min-h-11 items-center px-2 text-sm text-muted sm:inline-flex" aria-hidden="true">{{ $element }}</span>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            <span wire:key="paginator-{{ $name }}-page{{ $page }}" class="hidden sm:inline-flex">
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page" aria-label="Halaman {{ $page }}, halaman saat ini" class="{{ $base }} border-primary bg-tint text-on-tint">{{ $page }}</span>
                                @else
                                    <button type="button" wire:click="gotoPage({{ $page }}, '{{ $name }}')" x-on:click="{{ $scroll }}" class="{{ $idle }}" aria-label="Ke halaman {{ $page }}">{{ $page }}</button>
                                @endif
                            </span>
                        @endforeach
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <button type="button" wire:click="nextPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="{{ $idle }}">Berikutnya</button>
                @else
                    <span class="{{ $off }}" aria-disabled="true">Berikutnya</span>
                @endif
            </div>
        </nav>
    @endif
</div>
