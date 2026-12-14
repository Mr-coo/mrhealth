@php
    $scrollTo = $scrollTo ?? 'body';
    $scroll = $scrollTo !== false ? "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()" : '';
    $name = $paginator->getPageName();
    $isCursor = method_exists($paginator, 'getCursorName');
    $base = 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border px-3 text-sm font-medium';
    $idle = $base.' border-line bg-raised text-fg hover:bg-sunken';
    $off = $base.' border-line bg-sunken text-muted cursor-not-allowed';
@endphp
{{-- Simple (previous/next) pagination in Bahasa Indonesia with app tokens. --}}
<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-between gap-3">
            @if ($paginator->onFirstPage())
                <span class="{{ $off }}" aria-disabled="true">Sebelumnya</span>
            @elseif ($isCursor)
                <button type="button" wire:key="cursor-{{ $paginator->getCursorName() }}-{{ $paginator->previousCursor()->encode() }}" wire:click="setPage('{{ $paginator->previousCursor()->encode() }}','{{ $paginator->getCursorName() }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="{{ $idle }}">Sebelumnya</button>
            @else
                <button type="button" wire:click="previousPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="{{ $idle }}">Sebelumnya</button>
            @endif

            @if ($paginator->hasMorePages())
                @if ($isCursor)
                    <button type="button" wire:key="cursor-{{ $paginator->getCursorName() }}-{{ $paginator->nextCursor()->encode() }}" wire:click="setPage('{{ $paginator->nextCursor()->encode() }}','{{ $paginator->getCursorName() }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="{{ $idle }}">Berikutnya</button>
                @else
                    <button type="button" wire:click="nextPage('{{ $name }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="{{ $idle }}">Berikutnya</button>
                @endif
            @else
                <span class="{{ $off }}" aria-disabled="true">Berikutnya</span>
            @endif
        </nav>
    @endif
</div>
