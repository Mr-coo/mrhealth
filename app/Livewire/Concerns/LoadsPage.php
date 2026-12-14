<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

trait LoadsPage
{
    /**
     * Run a paginated query without letting a database failure turn the page into a 500.
     *
     * @return array{0: ?LengthAwarePaginator, 1: ?string}
     */
    protected function loadPage(Closure $query): array
    {
        try {
            return [$query(), null];
        } catch (Throwable $e) {
            report($e);
            Log::warning('List query failed: '.$e->getMessage());

            return [null, 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.'];
        }
    }
}
