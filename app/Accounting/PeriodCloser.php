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
    /** Closing a month freezes everything up to its end, so any earlier date counts as closed too. */
    public function isClosed(Carbon $date): bool
    {
        $latest = $this->latestClosedKey();

        return $latest !== null && $date->year * 12 + $date->month <= $latest;
    }

    /** First day that still accepts postings, or null when no month is closed. */
    public function firstOpenDay(): ?Carbon
    {
        $latest = $this->latestClosedKey();

        return $latest === null ? null : Carbon::create(intdiv($latest - 1, 12), ($latest - 1) % 12 + 1, 1)->addMonth()->startOfDay();
    }

    private function latestClosedKey(): ?int
    {
        $key = ClosedPeriod::query()->selectRaw('max(year * 12 + month) as k')->value('k');

        return $key === null ? null : (int) $key;
    }

    public function close(int $year, int $month, User $by): ClosedPeriod
    {
        if ($month < 1 || $month > 12 || $year < 2000 || $year > (int) now()->year + 1) {
            throw ValidationException::withMessages(['period' => 'Bulan atau tahun periode tidak valid.']);
        }

        return DB::transaction(function () use ($year, $month, $by) {
            $start = Carbon::create($year, $month, 1)->startOfDay();

            // Serialize concurrent closings; posting itself re-checks isClosed inside its own transaction.
            ClosedPeriod::query()->lockForUpdate()->get();

            if (ClosedPeriod::where('year', $year)->where('month', $month)->exists()) {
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
        }, attempts: 3);
    }
}
