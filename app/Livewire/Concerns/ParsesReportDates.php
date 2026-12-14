<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Carbon;
use Throwable;

trait ParsesReportDates
{
    /** A Y-m-d filter value as a date; anything unparseable falls back to the default. */
    protected function dateOr(string $value, Carbon $fallback): Carbon
    {
        try {
            return Carbon::createFromFormat('!Y-m-d', $value) ?: $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function authorizeAccounting(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'akuntansi']), 403);
    }
}
