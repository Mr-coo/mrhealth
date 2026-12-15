# MrHealth

MrHealth is a personal portfolio project: a clinic information system for a Klinik Utama (a specialist outpatient clinic, FKRTL in BPJS terms), built with Laravel 12 and Livewire 3. It covers patient registration, electronic medical records, pharmacy, cashier and double-entry accounting, plus BPJS (VClaim and Antrean RS) and SatuSehat (FHIR R4) integrations.

It is not production software, it has never been used by a real clinic, and it is not work experience. The demo data is fictional. The UI is in Bahasa Indonesia; code, comments and these docs are in English.

## Screenshots

Light theme unless stated.

![Dashboard with today's visits by poli, visit status and role-specific work lists](docs/screenshots/dashboard.jpg)

![Registration form for a BPJS patient after the participant check](docs/screenshots/registration-bpjs-check.jpg)

![Exam form with vitals, SOAP notes, ICD-10 diagnoses, procedures and prescription](docs/screenshots/exam-form.jpg)

![Pharmacy queue of prescriptions waiting to be dispensed](docs/screenshots/pharmacy-queue.jpg)

![Invoice of a BPJS visit that is closed as a claim receivable](docs/screenshots/invoice-bpjs.jpg)

![Trial balance for a period, debit and credit totals side by side](docs/screenshots/trial-balance.jpg)

![Balance sheet with assets against liabilities and equity](docs/screenshots/balance-sheet.jpg)

![Integration log detail showing a BPJS response after decryption](docs/screenshots/integration-log-bpjs-decrypted.jpg)

![SatuSehat sync list with one row per FHIR resource and its status](docs/screenshots/satusehat-syncs.jpg)

![Cashier queue in the dark theme](docs/screenshots/cashier-dark.jpg)

## Modules

- **Patients and master data:** patients with an automatic medical record number (`RM-000123` style), polis, practitioners, medicines (with a KFA code field), billable services, and curated ICD-10 and ICD-9-CM subsets.
- **Registration and queue:** pick a patient, poli, doctor and payer (`umum` or `bpjs`); a queue number per poli per day. A BPJS registration needs a referral (rujukan) number, checks eligibility and creates the SEP. A visit can be cancelled. Admin can also cancel visits stuck in the exam or pharmacy stage, and a section lists unfinished visits from earlier days.
- **Medical record:** vitals, SOAP notes, one primary and any number of secondary ICD-10 diagnoses, procedures, and a prescription. Finishing the exam queues the SatuSehat sync.
- **Pharmacy:** prescription queue, dispensing with stock movements, purchases (restock) and a stock list with a low-stock flag. Stock changes only through movements. "Obat tidak diambil" cancels an uncollected prescription without touching stock or the ledger, and the visit goes on to the cashier for the services.
- **Cashier:** an invoice per visit (services, dispensed medicines, admin fee). Umum invoices are paid in cash or by transfer. BPJS invoices become a receivable, and a settlement form records what BPJS actually paid for a month.
- **Accounting:** chart of accounts, automatic journals from clinic documents, manual journals, general ledger, trial balance, income statement, balance sheet, and month closing.
- **Integrations:** BPJS VClaim and Antrean RS, SatuSehat FHIR, an integration page with the active mode, a log of every call, test-connection buttons, and failed-sync retry (admin only).
- **Dashboard:** role-aware lists and counts read from the database.

Roles: `admin`, `pendaftaran`, `dokter`, `perawat`, `farmasi`, `kasir`, `akuntansi`. Routes and every Livewire action check the role.

## Integration architecture

Both integrations are plain service classes under `app/Integrations`. A mode switch in `.env` decides where requests go. In mock mode the clients still build, sign and parse real HTTP requests and responses. Only the socket is replaced: `MockTransport` is a Guzzle handler that hands the request to an in-process responder (`BpjsMockResponder`, `SatuSehatMockResponder`). The app never calls its own HTTP routes, because `php artisan serve` is single-threaded and would deadlock.

The same responders are also exposed as `/mock/bpjs/...` and `/mock/satusehat/...` HTTP routes so they can be tried with curl. The routes are registered in mock mode, and they answer only when `MOCK_HTTP_ROUTES=true` (default `false`), the environment is `local` or `testing`, and the credentials are not blank. Otherwise they return 404. The app itself does not use them.

### BPJS (VClaim and Antrean RS)

Implemented in `app/Integrations/Bpjs` from the public BPJS documentation. Every request:

1. Takes `X-timestamp`, the current UTC time in epoch seconds.
2. Signs it: `X-signature = base64(HMAC-SHA256("consId&timestamp", secret))`, sent with `X-cons-id` and `user_key`.

Every response carries an encrypted `response` field. The client reads it like this:

1. Key = SHA-256 of `consId + secret + timestamp` (raw 32 bytes). IV = the first 16 bytes of that hash.
2. base64-decode the field, then AES-256-CBC decrypt with that key and IV.
3. The plaintext is LZ-String compressed; run `decompressFromEncodedURIComponent` (package `nullpunkt/lz-string-php`).
4. JSON-decode the result.

The mock does the same steps in reverse, so a round trip exercises the real algorithm. Covered calls: participant by card number and by NIK, referral by number, SEP insert and delete, Antrean `add` and `updatewaktu` (task ids 3, 4, 5, 6, 7 and 99). Each call writes an `integration_logs` row with the decrypted response. The signature and `user_key` are never stored.

Registration order for a BPJS visit: participant and referral checks, then SEP insert, then the database transaction that saves the visit. BPJS calls never run inside a transaction, so their logs survive a rollback. If the visit save fails after the SEP exists, the SEP is deleted again. Antrean calls run after the database commit, are wrapped in try/catch and only log on failure, so a BPJS outage does not stop the clinic.

### SatuSehat

Implemented in `app/Integrations/SatuSehat`:

1. `SatuSehatAuth` gets an OAuth2 client-credentials token and caches it until one minute before expiry.
2. `IhsLookup` finds the patient and practitioner IHS numbers by NIK and stores them.
3. `EncounterBundleBuilder` turns a finished visit into one FHIR transaction Bundle: Encounter, Condition (ICD-10), Observation per vital sign (LOINC), Procedure (ICD-9-CM), Medication and MedicationRequest (KFA code). Resources reference each other through `urn:uuid:` full URLs, so one POST creates everything.
4. `SyncVisitToSatuSehat` (a queued job) posts the Bundle and records one `satusehat_syncs` row per resource with the returned id. API rejections are recorded as failed rows and not retried automatically; network failures are retried by the queue. The integration page has a retry button for failed visits, available to admin only.

## Mock versus live and sandbox

| Setting | Values | Default |
|---|---|---|
| `BPJS_MODE` | `mock`, `live` | `mock` |
| `SATUSEHAT_MODE` | `mock`, `sandbox` | `mock` |
| `MOCK_HTTP_ROUTES` | `true`, `false` | `false` |
| `APP_TIMEZONE` | any PHP timezone | `Asia/Jakarta` |

The active mode of each is shown on the Integration page.

Mock fixtures: a BPJS card number ending in 9 is inactive, a referral number starting with X does not exist, and a NIK ending in 0000 is unknown to the SatuSehat mock. The seeded demo uses these so failure paths have data to show.

To point at real endpoints, set the mode and credentials in `.env`.

- `BPJS_MODE=live` with `BPJS_CONS_ID`, `BPJS_SECRET`, `BPJS_USER_KEY`, `BPJS_PPK_CODE` and the VClaim and Antrean URLs. Never run against the real BPJS: see the limitations.
- `SATUSEHAT_MODE=sandbox` with `SATUSEHAT_CLIENT_ID`, `SATUSEHAT_CLIENT_SECRET`, `SATUSEHAT_ORGANIZATION_ID`, then fill `SATUSEHAT_SANDBOX_PATIENT_NIKS`, `SATUSEHAT_SANDBOX_PRACTITIONER_NIKS` and `SATUSEHAT_SANDBOX_LOCATION_IDS` (comma separated lists from the SatuSehat developer portal, polis in the order INT, ANA, BDM, SAR) and run `php artisan db:seed --class=SandboxSeeder`. That swaps the fictional NIKs for the sandbox dummy identities.

The `.env.example` credentials (`mock-cons-id` and so on) are placeholders for mock mode, not secrets.

## Running it

Requirements: PHP 8.2 or newer with the usual Laravel extensions, Composer, Node and npm, Docker.

```bash
docker compose up -d mysql      # MySQL 8 on 127.0.0.1:3306, database/user mrhealth, password secret
# wait until MySQL accepts connections (about 20 seconds on first start), or poll:
# docker compose exec mysql mysqladmin ping -h 127.0.0.1 -psecret
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve               # http://127.0.0.1:8000
php artisan queue:work          # second terminal: sends SatuSehat syncs
```

`php artisan serve` reads `.env` only when it starts, so restart it after changing `.env`. Do the same for `queue:work`. The queue is the `database` driver, and without a worker the exam still finishes, but no sync rows exist yet, so the visit does not appear on the SatuSehat page until a worker runs.

`php artisan migrate --seed` loads master data, the chart of accounts, ICD subsets and about two weeks of fictional clinic activity, created through the same actions the screens use (so journals, stock movements, integration logs and sync rows are real outputs of the app). If seeding fails partway, run `php artisan migrate:fresh --seed`. Dates and times use `Asia/Jakarta` (`APP_TIMEZONE`).

### Demo logins

Password `password` for all of them. They are created only when `APP_ENV` is `local` or `testing`.

| Role | Email |
|---|---|
| admin | `admin@mrhealth.test` |
| pendaftaran | `pendaftaran@mrhealth.test` |
| dokter | `dokter@mrhealth.test` |
| perawat | `perawat@mrhealth.test` |
| farmasi | `farmasi@mrhealth.test` |
| kasir | `kasir@mrhealth.test` |
| akuntansi | `akuntansi@mrhealth.test` |

## Tests

```bash
php artisan test
```

Pest feature tests on in-memory SQLite, with both integrations in mock mode. `phpunit.xml` sets its own credentials, so the values in `.env` do not matter for tests. At the time of writing the suite has 315 tests with 1650 assertions, all passing.

Covered: journal posting (unbalanced entries, closed periods, idempotency, reversal), each automatic journal and the trial balance, BPJS signature and encrypt/decrypt, BPJS registration with SEP and compensation, the SatuSehat Bundle contents and failure recording, the registration to exam to pharmacy to cashier flow for umum and BPJS, and role access on screens and Livewire actions.

## Walkthrough notes

`docs/walkthrough/` has one file per area (overview, registration and EMR, pharmacy and cashier, accounting, BPJS, SatuSehat): what the code does, where it lives, the main design decision, and likely interview questions.

## Limitations

- **BPJS has never been called live.** BPJS issues credentials only to registered facilities and vendors. The client is written from the public VClaim and Antrean RS documentation and tested against an in-process mock that implements the same signature and encryption. Field names, required parameters and error codes in real traffic may differ from what the mock accepts.
- **SatuSehat has not been run against the sandbox yet.** The client is built to the SatuSehat FHIR spec and tested against the in-app mock. The sandbox run is waiting for sandbox credentials, so nothing here is "verified against sandbox". The Bundle may need adjustments when it meets the real validator.
- **PCare (FKTP) is out of scope.** The clinic is a Klinik Utama, so the flow is VClaim SEP with a referral from a first-level facility, plus Antrean RS.
- **KFA medicine codes are placeholders.** The codes in `database/seeders/data/medicines.csv` (`93000101` onward) are sequential numbers assigned for the demo, not looked up in the Kemenkes KFA catalogue. A real SatuSehat run needs real KFA codes.
- **Cost price is the latest purchase price, not a moving average.** Each purchase overwrites the medicine's cost price, and dispensing books COGS at the cost stored on the prescription item. After a price rise the inventory value in the ledger (account 1301) can drift from stock times cost price. A moving average would remove that, and it was left out on purpose to keep the costing simple.
- **Mock referral check is partial.** The mock cannot tell whether a referral belongs to the patient or poli, so registration only checks that the referral exists.
- Out of scope: inpatient, lab and radiology, multi-branch, payroll, PPN/PPh tax, INA-CBGs and e-Klaim, a patient portal, and any production hardening such as backups or high availability.
