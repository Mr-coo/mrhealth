<?php

namespace App\Accounting;

use App\Models\ClosedPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PeriodCloser
{
    public function isClosed(Carbon $date): bool
    {
        return ClosedPeriod::where('year', $date->year)->where('month', $date->month)->exists();
    }

    public function close(int $year, int $month, User $by): ClosedPeriod
    {
        return DB::transaction(function () use ($year, $month, $by) {
            $start = Carbon::create($year, $month, 1)->startOfDay();

            if ($this->isClosed($start)) {
                throw ValidationException::withMessages(['period' => 'Periode ini sudah ditutup.']);
            }
            // The running month is still taking transactions.
            if ($start->greaterThanOrEqualTo(now()->startOfMonth())) {
                throw ValidationException::withMessages(['period' => 'Bulan berjalan atau bulan mendatang belum dapat ditutup.']);
            }

            // Every earlier month that has entries must already be closed.
            $closed = ClosedPeriod::all()->map(fn ($p) => sprintf('%04d-%02d', $p->year, $p->month))->all();
            $open = JournalEntry::where('date', '<', $start->toDateString())->pluck('date')
                ->map(fn ($d) => $d->format('Y-m'))->unique()->diff($closed)->sort()->values();

            if ($open->isNotEmpty()) {
                throw ValidationException::withMessages(['period' => "Tutup periode {$open->first()} terlebih dahulu (penutupan harus berurutan)."]);
            }

            return ClosedPeriod::create(['year' => $year, 'month' => $month, 'closed_by' => $by->id, 'closed_at' => now()]);
        });
    }
}
