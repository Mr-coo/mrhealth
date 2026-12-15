# SatuSehat (FHIR R4)

## What it does

After an exam finishes, a queued job sends the visit to SatuSehat as one FHIR transaction Bundle and records the outcome per resource. The integration page lists syncs, filters failed ones and retries them.

Honest status: tested against the in-app mock only. The sandbox run is waiting for sandbox credentials, so nothing is verified against the real sandbox. The seeded KFA medicine codes are sequential placeholders (`93000101` onward in `database/seeders/data/medicines.csv`), not real catalogue codes.

To run against the sandbox, set `SATUSEHAT_MODE=sandbox`, `SATUSEHAT_CLIENT_ID`, `SATUSEHAT_CLIENT_SECRET`, `SATUSEHAT_ORGANIZATION_ID`, `SATUSEHAT_SANDBOX_PATIENT_NIKS`, `SATUSEHAT_SANDBOX_PRACTITIONER_NIKS` and `SATUSEHAT_SANDBOX_LOCATION_IDS`, then `php artisan db:seed --class=SandboxSeeder`, restart the server and queue worker, and finish an exam.

## Main files

- `app/Integrations/SatuSehat/SatuSehatAuth.php`: token and cache.
- `app/Integrations/SatuSehat/FhirClient.php`, `SendsSatuSehatRequests.php`: HTTP, logging, mock transport.
- `app/Integrations/SatuSehat/IhsLookup.php`: IHS number by NIK.
- `app/Integrations/SatuSehat/EncounterBundleBuilder.php`: the Bundle.
- `app/Jobs/SyncVisitToSatuSehat.php`: orchestration and failure recording.
- `app/Integrations/SatuSehat/Mock/SatuSehatMockResponder.php`, `app/Http/Controllers/Mock/SatuSehatMockController.php`.
- `app/Livewire/Integration/SatuSehatSyncs.php`, `Overview.php`; `app/Models/SatuSehatSync.php`.
- `database/seeders/SandboxSeeder.php`, `config/satusehat.php`.
- `tests/Feature/Integrations/SatuSehatTest.php`.

## Key decisions

- **One transaction Bundle with `urn:uuid:` references.** Encounter, Condition, Observation, Procedure, Medication and MedicationRequest are in one POST. Resources point at each other by `fullUrl` and the server swaps in real ids, so there are no ordering round trips and the encounter is created whole or not at all. The builder (`EncounterBundleBuilder`) is pure: it reads the visit and makes no HTTP calls, so it is easy to test.
- **Coding systems:** ICD-10 for diagnoses, ICD-9-CM for coded procedures, LOINC (vital-signs codes) with UCUM units for observations, and the KFA system URL for medicines.
- **API failures are recorded, not thrown (ruling R6).** The job catches `SatuSehatException` and writes failed `SatuSehatSync` rows with the server's message. Only a network failure (`ConnectionException`) is rethrown so the queue retries it (3 tries, 60 s backoff). After the last try `failed()` writes a visible failed row. Reasons: a rejected Bundle will not succeed by being resent unchanged, and the clinic flow must not depend on SatuSehat.
- **Missing IHS number is a clear failure, not a crash.** `ensureIhsNumbers` looks up patient and practitioner by NIK and stores the result; if SatuSehat does not know the person, a failed `Bundle` row says so.
- **Idempotent re-run.** If any row of the visit is already `success`, the job returns; rows of an earlier failed attempt are replaced (`replaceRows`) with the new attempt's rows, and `attempts` counts up.
- **Blank organization id stops before sending.** The Bundle needs it in identifiers and `serviceProvider`, so the job records that instead of posting something the server will reject.
- **Token cached until one minute before expiry**, and a 401 clears the cache and retries once (`FhirClient::send`).
- **Credentials are not logged.** The client secret and the bearer token are not stored in `integration_logs`, and the access token in the stored response is replaced with `[redacted]`.
- **Encounter location is omitted** when a poli has no SatuSehat Location id, instead of sending `Location/null`.

## Interview questions

**Why a transaction Bundle and not separate POSTs?**
The Condition and Observation need the Encounter id. With `urn:uuid:` references the server resolves them inside one atomic request. Separate POSTs would need the Encounter first, then partial-failure handling for the rest.

**What happens when SatuSehat rejects the Bundle?**
The job writes failed rows with the response body and ends normally. An admin sees them on the SatuSehat page and only an admin can retry, which dispatches the job again for that visit. See `SyncVisitToSatuSehat::handle` and `SatuSehatSyncs::retry`.

**Why not let the queue retry every failure?**
A 400 about a bad code will fail identically each time, and retries would only add noise. Network errors are different and are retried.

**How do you avoid duplicates in SatuSehat?**
Before posting, the job exits if any row for the visit is `success`. The retry button only works for visits that have rows and no successful row. This protects against re-posting an accepted Bundle, but it cannot protect against a response lost after the server accepted it; that gap exists.

**How are patients and doctors identified?**
By NIK, through a search on the SatuSehat NIK identifier system (`IhsLookup`), and the resulting IHS number is saved on the patient or practitioner. `SandboxSeeder` clears stored IHS numbers when it changes a NIK.

**How good is the evidence that the Bundle is valid?**
Tests check the structure (resource types, references, codes, one entry per resource, id parsing, failure rows). The mock only rejects a Condition without an ICD-10 code. The real validator is stricter and has not been tried. Profiles, required extensions and code systems may need changes at the sandbox run.
