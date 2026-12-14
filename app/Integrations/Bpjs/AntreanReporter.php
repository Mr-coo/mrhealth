<?php

namespace App\Integrations\Bpjs;

use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends Antrean RS calls for the clinic flow. They run after the surrounding
 * transaction commits and never throw: a BPJS outage must not stop registration,
 * the exam or the pharmacy. Failures stay visible in the integration log.
 */
class AntreanReporter
{
    /** Register the booking, then report task 3 (waiting) once the booking was accepted. */
    public static function registered(Visit $visit): void
    {
        self::afterCommit(function () use ($visit) {
            $antrean = app(AntreanService::class);
            if ($antrean->add($visit)->ok()) {
                $antrean->updateTask($visit, 3);
            }
        });
    }

    public static function task(Visit $visit, int $taskId): void
    {
        self::afterCommit(fn () => app(AntreanService::class)->updateTask($visit, $taskId));
    }

    private static function afterCommit(callable $call): void
    {
        DB::afterCommit(function () use ($call) {
            try {
                $call();
            } catch (\Throwable $e) {
                Log::warning('Antrean RS call failed: '.$e->getMessage());
            }
        });
    }
}
