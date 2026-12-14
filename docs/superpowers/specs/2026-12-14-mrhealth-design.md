# MrHealth: Clinic Information System (Design)

Date: 2026-12-14
Status: draft, awaiting owner approval

## 1. Intent and why

MrHealth is a portfolio project. Its owner is applying for a **Full Stack Laravel Programmer** role at a company that builds healthcare and accounting software in Indonesia. The application form asks whether the candidate has experience with:

1. Accounting system development
2. Healthcare facility operational apps (electronic medical records, clinic or hospital information systems)
3. SatuSehat integration (Kemenkes, FHIR R4)
4. BPJS integration
5. Remote work (not a code concern)

The owner wants one project that genuinely covers points 1 to 4, published on **GitHub**, so they can point reviewers to it and explain it in an interview. Reviewers are Indonesian developers and recruiters familiar with SIMRS/SIMKlinik systems.

Success means: a reviewer opens the repo, recognizes a real clinic system with real-shaped integrations and real double-entry accounting, and the owner can walk through any part of it when asked.

## 2. Goals

- A working Laravel 12 clinic app covering registration, medical records, pharmacy, cashier, accounting.
- A SatuSehat client that speaks real FHIR R4 to the official staging (sandbox) API when credentials are set, and to an in-app mock otherwise.
- A BPJS VClaim + Antrean RS client that implements the real security layer (HMAC-SHA256 signature, AES-256-CBC decryption, LZ-String decompression), tested against an in-app mock server that encrypts responses exactly like BPJS.
- Double-entry accounting with automatic journals from clinic transactions and standard financial reports.
- Clean, idiomatic, explainable code with feature tests and an honest README.

## 3. Non-goals

- Production readiness for a real clinic (no HA, no backups, no regulatory certification).
- A live BPJS connection (BPJS issues credentials only to registered health facilities).
- PCare (FKTP) integration, inpatient (rawat inap), lab/radiology modules, multi-branch, payroll, tax (PPN/PPh) handling, INA-CBGs grouping, e-Klaim.
- A patient-facing portal or mobile app.

## 4. Anti-goals (failure even if it works)

- **Any claim the project does not support.** The README must say plainly it is a personal portfolio project, BPJS runs against a mock, and SatuSehat runs against mock or sandbox. No "used by N clinics", no invented stats, no badges claiming compliance.
- **A mock pretending to be a real connection.** The UI shows the current integration mode (`mock` / `sandbox`) on the Integration page.
- **Code the owner cannot explain.** Prefer plain Laravel conventions over clever abstractions. Integration code gets short comments pointing to the relevant spec step.
- **AI-slop UI** (see section 9; antislop rules apply in "during" mode).

## 5. Constraints

- Owner machine: Windows 11, PHP 8.2.29, Node 24, Docker 28, Git. No Composer installed (install Composer locally into the project or user profile). No local MySQL.
- Laravel 12 (supports PHP 8.2).
- The project folder `MrHealth/` is currently empty; it becomes the repo root.
- Demo data is fictional and obviously so (seeded demo patients, demo doctors). No real people's NIK; generate NIK-shaped dummy numbers.

## 6. Approaches considered

| Option | Trade-off | Decision |
|---|---|---|
| **A. Laravel 12 + Livewire 3 + Blade + Tailwind** | One app, interactive without a separate JS app; matches what Indonesian SIMRS job posts mean by "Full Stack Laravel". Less showcase of Vue/React. | **Chosen by owner.** |
| B. Laravel 12 + Inertia + Vue 3 | SPA feel, shows modern JS. About twice the frontend code and more to explain that is not Laravel. | Not chosen. |
| C. Laravel API + separate React/Next | Two repos, reads less like "Laravel full stack". | Dropped. |

## 7. Decisions (owner decided)

- Stack: option A.
- Integrations: service classes with a `mock` / `live` switch in `.env`; mock endpoints live inside the same app.
- Published on the owner's GitHub.
- Antislop "during" mode for all UI work.
- Visual direction as in section 9 (owner agreed).
- SatuSehat: the owner will register for sandbox credentials. Build against the mock first; add a "verified against sandbox" step once credentials arrive.
- No hard deadline: build the full scope, in the order in 9a.
- No hosted demo: GitHub repo with screenshots and docker compose instructions only.

## 8. Functional design

### 8.1 Platform

- Laravel 12, Livewire 3, Blade, Tailwind CSS 4, Alpine (bundled with Livewire).
- MySQL 8 via `docker compose` for running the app; SQLite in-memory for tests. *(Builder's call, stated to owner.)*
- Auth: Laravel Breeze-style login (Livewire stack) or a hand-rolled login; roles via `spatie/laravel-permission`.
- Roles: `admin`, `pendaftaran` (registration), `dokter`, `perawat`, `farmasi`, `kasir`, `akuntansi`. Seed one demo user per role, credentials listed in README.
- Queue: `database` driver; integration sends run as jobs.
- Tests: Pest.
- Money: stored as `bigint` rupiah (IDR has no practical minor unit). *(Builder's call.)*

### 8.2 Master data

- **Pasien (Patient):** auto medical record number (`no_rm`, e.g. `RM-000123`), NIK, BPJS card number (nullable), name, gender, birth date, address, phone, SatuSehat IHS number (nullable, filled by lookup).
- **Dokter/Tenaga Kesehatan (Practitioner):** name, NIK, SIP number, poli, SatuSehat IHS number.
- **Poli (clinic unit):** name, internal code, BPJS poli code (e.g. `INT`, `GIG`, `ANA`, `UMU`), SatuSehat Location id.
- **Obat (Medicine):** name, KFA code (SatuSehat medicine terminology), unit, sell price, cost price, stock.
- **Tindakan (Service/procedure):** name, price, optional ICD-9-CM code.
- **ICD-10 and ICD-9-CM:** seeded with a curated subset of common outpatient codes (a few hundred), searchable. Full lists are out of scope.
- **Organization settings:** clinic name, SatuSehat organization id, BPJS PPK code.

### 8.3 Registration and queue (Pendaftaran)

- Search or create a patient, choose poli, doctor, payer (`umum` or `bpjs`).
- Queue number per poli per day (e.g. `GIG-007`).
- For BPJS: check participant eligibility (VClaim `peserta` by card number or NIK), look up referral (`rujukan`), create SEP; store SEP number on the visit. Also send the queue to Antrean RS (`antrean/add`) and update task ids as the visit moves (registration, start exam, finish, pharmacy).
- Visit status flow: `terdaftar` → `diperiksa` → `selesai_periksa` → `farmasi` → `dibayar` / `klaim_bpjs`. Cancelling a BPJS visit deletes the SEP.

### 8.4 Medical record (Rekam Medis)

- Per visit: SOAP notes, vitals (systolic, diastolic, pulse, temperature, respiration rate, weight, height), diagnoses (one primary + secondary ICD-10), procedures (ICD-9-CM + Tindakan for billing), prescription (medicine, dose, quantity, instructions).
- Patient history view: previous visits with diagnoses and prescriptions.
- Finishing the exam triggers the SatuSehat sync job.

### 8.5 Pharmacy (Farmasi)

- Queue of prescriptions; dispensing reduces stock and records a stock movement.
- Medicine purchase (restock) form: supplier name, items, cost; increases stock.
- Low-stock indicator.

### 8.6 Cashier (Kasir)

- Invoice built from the visit: tindakan + dispensed medicines + admin fee.
- `umum`: record payment (cash or transfer) → visit `dibayar`.
- `bpjs`: no patient payment; the invoice total becomes a BPJS receivable → visit `klaim_bpjs`.
- Printable invoice (browser print stylesheet).

### 8.7 Accounting (Akuntansi)

- **Chart of accounts** seeded for a small Indonesian clinic (Kas, Bank, Piutang BPJS, Persediaan Obat, Hutang Usaha, Modal, Pendapatan Jasa Medis, Pendapatan Obat, HPP Obat, Beban Operasional, Selisih Klaim BPJS, etc.). Builder picks account numbering.
- **Journal entries** with lines (account, debit, credit). Posting is refused unless total debit = total credit and the entry has at least two lines.
- **Automatic journals** (each tied to its source document, idempotent):
  - Payment (umum): Dr Kas/Bank, Cr Pendapatan Jasa Medis + Pendapatan Obat.
  - BPJS visit closed: Dr Piutang BPJS, Cr Pendapatan Jasa Medis + Pendapatan Obat.
  - BPJS claim settlement (manual form: claim period, amount paid): Dr Bank, Cr Piutang BPJS; any difference to Selisih Klaim BPJS.
  - Dispense: Dr HPP Obat, Cr Persediaan Obat (at cost price).
  - Medicine purchase: Dr Persediaan Obat, Cr Kas or Hutang Usaha.
- **Manual journal** form for adjustments.
- **Reports** for a chosen period: General Ledger (per account), Trial Balance, Income Statement (Laba Rugi), Balance Sheet (Neraca). Balance sheet must balance; show a visible amber warning if it does not.
- **Period closing:** lock a month; posting into a locked month is refused.

### 8.8 SatuSehat integration

- Config: `SATUSEHAT_MODE=mock|sandbox`, client id, client secret, organization id, base URLs (auth and FHIR) from `.env`.
- OAuth2 client-credentials token, cached until shortly before expiry.
- Lookups: Patient by NIK → IHS number; Practitioner by NIK → IHS number.
- On exam finish, a queued job builds and POSTs a FHIR **Bundle (transaction)** containing: Encounter, Condition (ICD-10), Observation per vital sign (LOINC codes), Procedure (ICD-9-CM), MedicationRequest (KFA). Store returned resource ids.
- Sync log table: visit, resource type, status (`pending`/`success`/`failed`), request, response, attempts. Retry button in UI.
- Mock mode: in-app routes under `/mock/satusehat/...` that validate basic structure and return realistic FHIR responses with generated ids.

### 8.9 BPJS integration (VClaim + Antrean RS)

- Config: `BPJS_MODE=mock|live`, cons id, secret key, user key, base URLs.
- Request signing: `X-cons-id`, `X-timestamp` (UTC epoch seconds), `X-signature` = base64(HMAC-SHA256(`consid&timestamp`, secret)), `user_key`.
- Response handling: AES-256-CBC decrypt with key = SHA256(`consid` + `secret` + `timestamp`) and IV = first 16 bytes of that hash, then LZ-String `decompressFromEncodedURIComponent`, then JSON decode. Use a maintained PHP LZ-String package.
- Endpoints covered: VClaim peserta (by card number, by NIK), rujukan by number, SEP insert, SEP delete; Antrean add, update task id.
- Mock mode: in-app routes under `/mock/bpjs/...` that verify the signature headers and return responses encrypted and compressed the same way, with realistic `metaData`/`response` shapes, including failure cases (inactive participant, invalid referral).
- API log table for every call (endpoint, status, duration, request, decrypted response).

### 8.10 Integration page

- Shows current mode for SatuSehat and BPJS, recent API logs, failed syncs with retry, and a "test connection" action per service.

### 8.11 Dashboard

- Today's visits by poli, visits by status, failed SatuSehat syncs, top diagnoses this month, revenue this month (from the ledger). All numbers come from the database.

### 8.12 Tests (minimum)

- Journal posting refuses unbalanced entries and locked periods.
- Each automatic journal produces the expected lines; trial balance balances after a full seeded flow.
- BPJS signature matches a known vector; encrypt (mock) → decrypt (client) round trip.
- SatuSehat Bundle contains the expected resources and references for a sample visit.
- Registration → exam → pharmacy → cashier happy path for `umum` and `bpjs`.

### 8.13 README

- What it is (personal portfolio project), what it covers, screenshots per module, architecture of the integrations with the signature/decryption steps explained, how to run (docker compose, seed, demo logins), how to switch SatuSehat to sandbox, honest limitations.

## 9. UI direction (owner agreed; antislop during)

Design Read: *Internal clinic operations tool for clinic staff using it all day, in a calm, dense, utilitarian language, dial ENERGY 1 / RHYTHM 1 / MOTION 1.*

- **Feel:** calm working tool; clear tables, fast forms, one focal point per screen.
- **Color:** deep teal-green primary; warm off-white neutrals; one amber accent reserved for attention states (failed sync, unbalanced journal, BPJS pending). Max 2 core colors + amber.
- **Type:** IBM Plex Sans (tabular figures for record numbers, codes, money).
- **Logo:** text wordmark "MrHealth". No invented icon.
- **Theme:** light default plus a working dark mode toggle; both verified.
- **Language:** UI in Bahasa Indonesia; code, comments and README in English.
- **Layout:** left sidebar navigation (only to modules that exist, filtered by role), content area. Every data view has empty, loading and error states. Keyboard operable, visible focus, WCAG AA contrast, mobile usable (sidebar collapses).
- Antislop Delivery Gate report is produced at the end of UI work.

## 9a. Builder's calls after review (owner to check)

- **Facility type: Klinik Utama (FKRTL).** VClaim SEP, rujukan and Antrean RS are FKRTL workflows, so the demo clinic is a Klinik Utama with specialist polis (e.g. Penyakit Dalam `INT`, Anak `ANA`, Gigi/Bedah Mulut `BDM`, Saraf `SAR`); no `UMU`. BPJS registration requires a referral (rujukan) number. README states PCare/FKTP is out of scope.
- **Corrections use reversing journals.** Posted journals are never edited or deleted. Cancelling a paid/dispensed/claimed visit posts a reversing entry dated in the current open period (never into a locked month) and marks the source document cancelled. A visit can be cancelled freely before any posting.
- **Build order:** platform + master data → registration/EMR/pharmacy/cashier happy path (umum and bpjs) → accounting with auto-journals and reports → BPJS client + mock → SatuSehat client + mock → integration page, dashboard → UI polish, dark mode, antislop gate → README and screenshots. Each step leaves the repo runnable, so a partial repo is still presentable.
- **Explainability:** an agent implements; the repo gets `docs/walkthrough/` notes per module (what it does, where the code is, the key decision) and small, readable commits, so the owner can study it before an interview.
- **SatuSehat seed profile:** a `sandbox` seed profile with config slots for the Kemenkes sandbox dummy NIKs, organization id and location ids. The README claims "verified against sandbox" only if that was actually done; otherwise "built to the SatuSehat spec, tested against the in-app mock".

## 10. Left to the builder

- Table names, column details, Livewire component breakdown, folder structure.
- Account numbering, exact seeded ICD/KFA subsets, LOINC codes per vital.
- Mock response contents beyond the shapes described.
- Whether invoice printing uses a print stylesheet or a PDF package.
