<?php

namespace App\Jobs;

use App\Enums\SyncStatus;
use App\Integrations\SatuSehat\EncounterBundleBuilder;
use App\Integrations\SatuSehat\Exceptions\SatuSehatException;
use App\Integrations\SatuSehat\FhirClient;
use App\Integrations\SatuSehat\IhsLookup;
use App\Models\SatuSehatSync;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends a finished visit to SatuSehat as one transaction Bundle and records one
 * SatuSehatSync row per resource.
 *
 * SatuSehat errors (HTTP 4xx/5xx, unknown NIK) are recorded as failed rows and
 * the job ends normally: the clinic flow never depends on SatuSehat, and a
 * rejected bundle will not succeed by retrying it unchanged. Only network
 * failures (ConnectionException) are thrown, so the queue retries them.
 */
class SyncVisitToSatuSehat implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public Visit $visit) {}

    public function handle(IhsLookup $ihs, EncounterBundleBuilder $builder, FhirClient $fhir): void
    {
        $visit = Visit::with(['patient', 'practitioner'])->findOrFail($this->visit->id);

        // Already accepted by SatuSehat: posting again would create duplicate resources.
        if ($this->rows()->where('status', SyncStatus::Success)->exists()) {
            return;
        }

        $attempt = (int) $this->rows()->max('attempts') + 1;
        $bundle = null;

        // Without an organization id the Medication identifiers and the server reject the bundle: say so, send nothing.
        if (blank(config('satusehat.organization_id'))) {
            $this->replaceRows([['resource_type' => 'Bundle', 'status' => SyncStatus::Failed, 'response' => 'ID organisasi SatuSehat belum diatur', 'attempts' => $attempt]]);

            return;
        }

        try {
            $missing = $this->ensureIhsNumbers($visit, $ihs);
            if ($missing !== null) {
                $this->replaceRows([['resource_type' => 'Bundle', 'status' => SyncStatus::Failed, 'response' => $missing, 'attempts' => $attempt]]);

                return;
            }

            $bundle = $builder->build($visit);
            $this->replaceRows(array_map(fn (array $entry) => [
                'resource_type' => $entry['resource']['resourceType'],
                'local_ref' => $entry['fullUrl'],
                'status' => SyncStatus::Pending,
                'request' => $entry['resource'],
                'attempts' => $attempt,
            ], $bundle['entry']));

            $this->recordResponse($fhir->post('/', $bundle));
        } catch (SatuSehatException $e) {
            $error = is_array($e->body) ? (string) json_encode($e->body) : $e->getMessage();

            if ($bundle === null) {
                // Failed during the IHS lookup, before any bundle rows existed.
                $this->replaceRows([['resource_type' => 'Bundle', 'status' => SyncStatus::Failed, 'response' => $error, 'attempts' => $attempt]]);
            } else {
                $this->rows()->where('status', SyncStatus::Pending)->update(['status' => SyncStatus::Failed, 'response' => $error]);
            }
        }
    }

    /** Called by the queue after the last retry of a network failure. */
    public function failed(?Throwable $e): void
    {
        $message = 'SatuSehat tidak dapat dihubungi: '.$e?->getMessage();

        // The failure happened before any row was written (for example the IHS lookup): keep one visible row.
        if (! $this->rows()->exists()) {
            SatuSehatSync::create(['visit_id' => $this->visit->id, 'resource_type' => 'Bundle', 'local_ref' => null, 'status' => SyncStatus::Failed, 'response' => $message]);

            return;
        }

        $this->rows()->where('status', SyncStatus::Pending)->update(['status' => SyncStatus::Failed, 'response' => $message]);
    }

    /** Fill missing IHS numbers by NIK and keep them. Returns the reason when one cannot be found. */
    private function ensureIhsNumbers(Visit $visit, IhsLookup $ihs): ?string
    {
        if (blank($visit->patient->ihs_number)) {
            $id = $ihs->patientByNik($visit->patient->nik);
            if ($id === null) {
                return 'Pasien belum terdaftar di SatuSehat';
            }
            $visit->patient->update(['ihs_number' => $id]);
        }

        if (blank($visit->practitioner->ihs_number)) {
            $id = $ihs->practitionerByNik($visit->practitioner->nik);
            if ($id === null) {
                return 'Tenaga medis belum terdaftar di SatuSehat';
            }
            $visit->practitioner->update(['ihs_number' => $id]);
        }

        return null;
    }

    /** The transaction-response lists one entry per request entry, in the same order. */
    private function recordResponse(array $response): void
    {
        $rows = $this->rows()->where('status', SyncStatus::Pending)->orderBy('id')->get();

        foreach ($rows as $i => $row) {
            $answer = $response['entry'][$i]['response'] ?? null;
            // Prefer the explicit resourceID. Otherwise read the id out of location, which is
            // "<Type>/<id>/_history/<version>" and may be a relative or an absolute URL.
            $remoteId = $answer['resourceID'] ?? null;
            if (blank($remoteId) && preg_match('#([A-Za-z]+)/([^/]+)/_history/#', (string) ($answer['location'] ?? ''), $m)) {
                $remoteId = $m[2];
            }
            $ok = str_starts_with((string) ($answer['status'] ?? ''), '2') && filled($remoteId);

            $row->update([
                'status' => $ok ? SyncStatus::Success : SyncStatus::Failed,
                'remote_id' => $ok ? $remoteId : null,
                'response' => $answer !== null ? json_encode($answer) : 'Tidak ada respons untuk entri ini',
            ]);
        }
    }

    /** Swap the visit's previous (unsuccessful) rows for this attempt's rows. */
    private function replaceRows(array $rows): void
    {
        DB::transaction(function () use ($rows) {
            $this->rows()->delete();
            foreach ($rows as $row) {
                SatuSehatSync::create(['visit_id' => $this->visit->id] + $row);
            }
        });
    }

    private function rows(): Builder
    {
        return SatuSehatSync::where('visit_id', $this->visit->id);
    }
}
