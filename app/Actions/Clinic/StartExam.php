<?php

namespace App\Actions\Clinic;

use App\Enums\VisitStatus;
use App\Integrations\Bpjs\AntreanReporter;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartExam
{
    public function handle(Visit $visit, User $by): Visit
    {
        return DB::transaction(function () use ($visit) {
            // Re-read under lock so two clicks cannot both start the exam.
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($fresh->status !== VisitStatus::Terdaftar) {
                throw ValidationException::withMessages(['visit' => 'Pemeriksaan hanya bisa dimulai dari kunjungan yang berstatus terdaftar.']);
            }

            $fresh->update(['status' => VisitStatus::Diperiksa, 'exam_started_at' => now()]);
            AntreanReporter::task($fresh, 4);

            return $fresh;
        });
    }
}
