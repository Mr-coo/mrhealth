<?php

namespace App\Actions\Clinic;

use App\Enums\VisitStatus;
use App\Integrations\Bpjs\AntreanReporter;
use App\Jobs\SyncVisitToSatuSehat;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class FinishExam
{
    public function handle(Visit $visit, User $by): Visit
    {
        return DB::transaction(function () use ($visit) {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($fresh->status !== VisitStatus::Diperiksa) {
                throw ValidationException::withMessages(['visit' => 'Pemeriksaan hanya bisa diselesaikan dari kunjungan yang sedang diperiksa.']);
            }

            if ($fresh->diagnoses()->where('is_primary', true)->count() !== 1) {
                throw ValidationException::withMessages(['diagnosis' => 'Tetapkan tepat satu diagnosis utama sebelum menyelesaikan pemeriksaan.']);
            }

            if (! $fresh->vitalSign()->exists()) {
                throw ValidationException::withMessages(['vitals' => 'Tanda vital belum diisi.']);
            }

            $hasItems = $fresh->prescription()->exists() && $fresh->prescription->items()->exists();

            $fresh->update([
                'status' => $hasItems ? VisitStatus::Farmasi : VisitStatus::SelesaiPeriksa,
                'exam_finished_at' => now(),
            ]);

            AntreanReporter::task($fresh, 5);
            if ($hasItems) {
                AntreanReporter::task($fresh, 6); // the prescription now waits at the pharmacy
            }

            // Send the encounter to SatuSehat once the exam is committed. The job records API
            // failures itself; the catch covers a queue that cannot accept the job (or, with the
            // sync driver, a network failure while running it), which must not turn the already
            // finished exam into an error for the doctor.
            DB::afterCommit(function () use ($fresh) {
                try {
                    SyncVisitToSatuSehat::dispatch($fresh);
                } catch (\Throwable $e) {
                    Log::warning('SatuSehat sync dispatch failed for visit '.$fresh->id.': '.$e->getMessage());
                }
            });

            return $fresh;
        });
    }
}
