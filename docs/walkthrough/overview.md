# Overview

## What it does

MrHealth is a clinic information system for a Klinik Utama. A patient is registered at a poli, examined by a doctor, gets medicine at the pharmacy, pays (or is claimed to BPJS) at the cashier, and every money movement ends up in a double-entry ledger. BPJS and SatuSehat are called along the way, against in-process mocks by default.

Visit status flow (`app/Enums/VisitStatus.php`): `terdaftar`, `diperiksa`, `selesai_periksa`, `farmasi`, `dibayar` or `klaim_bpjs`, and `batal` for a cancelled visit. A visit with a prescription goes `diperiksa` to `farmasi` when the exam finishes, and to `selesai_periksa` when the pharmacy dispenses; a visit without one goes straight to `selesai_periksa`. The cashier works on `selesai_periksa`. If the patient does not collect the medicine, the pharmacy action "Obat tidak diambil" (`DeclinePrescription`) cancels the prescription and moves `farmasi` to `selesai_periksa` with no stock movement and no journal, so only services and the admin fee are billed. Admin can cancel a visit stuck in `terdaftar`, `diperiksa`, `farmasi` or `selesai_periksa` (without an invoice) from the registration queue, which also lists unfinished visits from earlier days.

The app timezone is `Asia/Jakarta` (`APP_TIMEZONE`), so "today" and stored times follow clinic time.

## Main files

- `routes/web.php`: all routes, grouped by role middleware. Mock HTTP routes at the bottom: registered in mock mode, served only when `MOCK_HTTP_ROUTES=true`, the environment is local or testing, and the credentials are not blank.
- `app/Support/Navigation.php`: the role list (`ROLES`) and the sidebar items, defined once.
- `app/Actions/**`: business operations as single-purpose classes (`RegisterVisit`, `FinishExam`, `DispensePrescription`, `BuildInvoice`, `PayInvoice`, `CancelVisit`, ...). Screens call them; tests call them directly.
- `app/Livewire/**`: one component per screen. They check the role in `mount()` and again in every mutating method.
- `app/Accounting/**`: journal posting, automatic journals, period closing, reports.
- `app/Integrations/**`: BPJS and SatuSehat clients, mocks, and `MockTransport`.
- `database/seeders/DemoSeeder.php`: master data and about two weeks of activity created through the real actions.
- `tests/Feature/**`: Pest tests, SQLite in memory.

## Key decisions

- **Actions instead of fat components.** Business rules live in `app/Actions` and `app/Accounting`, so a rule is written once and the seeder, the screens and the tests all go through it. The demo data therefore has real journals, stock movements and logs, not hand-inserted rows.
- **Authorization twice.** Route middleware does not run again on `/livewire/update`, so every Livewire component re-checks the role in `mount()` and in each action (`authorizeAdmin()` in `Master/CrudComponent.php`, `authorizeAccess()` in `Patients/Form.php`).
- **Money is `bigint` rupiah.** No decimals and no floats anywhere, so sums are exact.
- **The clinic never depends on an integration.** BPJS Antrean calls and the SatuSehat sync cannot block or fail a registration, exam or dispense. The one exception is deliberate: a BPJS registration needs a valid SEP.
- **Mode switch, not two code paths.** In mock mode the same client builds a real signed HTTP request; only the socket is replaced (`app/Integrations/MockTransport.php`).
- **Demo logins only in local and testing** (`database/seeders/DatabaseSeeder.php`).

## Interview questions

**Why Livewire and not an SPA?**
It keeps one Laravel app and no separate JS codebase to maintain, and the screens are forms and tables. The spec records the alternatives (Inertia with Vue, a separate React app) and that Livewire was chosen.

**Where do business rules live?**
In `app/Actions` (clinic, billing, pharmacy) and `app/Accounting`. Livewire components validate input, call an action and show the result. Example: `PayInvoice::handle` is called by `Cashier/InvoiceShow` and by tests.

**How do you stop a user from calling an action they cannot see?**
Role middleware on routes, plus `abort_unless(...hasAnyRole...)` in `mount()` and in each mutating Livewire method, because Livewire update requests do not pass through the route middleware again. Tests call Livewire methods as the wrong role and expect 403 (for example `AccountingScreensTest`).

**How are concurrent edits handled?**
Actions re-read the row under `lockForUpdate()` inside a transaction before changing state (`FinishExam`, `DispensePrescription`, `PayInvoice`). Numbers that must be unique (queue number, invoice number, journal number) are computed under lock, backed by unique indexes, and retried once on a collision.

**How does the demo data get there?**
`DemoSeeder` runs the same actions as the screens with the clock moved to each past day, then BPJS and SatuSehat run through their mocks. It is skipped in production and does nothing if visits already exist.

**What would be needed to use it in a real clinic?**
Much: real BPJS credentials and a certified client, verified SatuSehat runs, real KFA codes, backups, audit and access hardening, and review by someone who runs a clinic. The README limitations section lists what is not done.
