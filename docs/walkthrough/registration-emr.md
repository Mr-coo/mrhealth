# Registration and medical record

## What it does

Registration creates a visit with a per-poli, per-day queue number (`INT-007`). Payer `umum` needs nothing more. Payer `bpjs` needs a referral number, checks the participant and the referral against VClaim, and creates the SEP before the visit is saved. The doctor then starts the exam, records vitals, SOAP notes, diagnoses, procedures and a prescription, and finishes the exam, which moves the visit on and queues the SatuSehat sync.

## Main files

- `app/Actions/Clinic/RegisterVisit.php`: validation, BPJS checks, SEP, queue number, visit insert.
- `app/Actions/Clinic/StartExam.php`, `FinishExam.php`: status changes under lock, Antrean task ids 4, 5, 6, SatuSehat dispatch.
- `app/Actions/Clinic/CancelVisit.php`: cancellation at any stage. The registration queue lets pendaftaran cancel `terdaftar` visits and admin cancel `terdaftar`, `diperiksa`, `farmasi` and `selesai_periksa` visits that have no invoice, including earlier-day leftovers. The exam worklist also lists `diperiksa` visits from earlier days so a doctor can finish them.
- `app/Livewire/Registration/Create.php`, `Queue.php`; `app/Livewire/Exam/Worklist.php`, `Form.php`; `app/Livewire/Patients/*`.
- `app/Models/Patient.php` (record number `RM-` plus six digits), `Visit.php`, `Diagnosis.php`, `VitalSign.php`, `Prescription.php`.
- `tests/Feature/Clinic/*`.

## Key decisions

- **SEP is created before the database transaction, with compensation.** `RegisterVisit` runs eligibility, referral and SEP insert first, outside any transaction. Then a transaction saves the visit. If that save fails after the SEP exists, `compensate()` calls `deleteSep`. Reason: a BPJS call inside a transaction would lose its integration log on rollback, and a slow BPJS call would hold row locks. Known gap: a crash between the two steps can leave an orphan SEP, which is visible in the integration log.
- **Unique-index race handled twice.** An early unlocked check refuses a duplicate active registration before any SEP is made; the authoritative check runs under `lockForUpdate()` in `create()`. A unique-index collision on the queue number recomputes once, then shows a field error (`insertWithRetry`).
- **Antrean RS is reported after commit and never throws.** `AntreanReporter` uses `DB::afterCommit` and a try/catch that only logs. It runs for every visit (JKN and non-JKN), at registration (add, then task 3), exam start (4), exam finish (5), prescription waiting (6), dispense (7) and cancel (99).
- **Cancelling a BPJS visit deletes the SEP first.** `CancelVisit::deleteSep` runs outside the transaction; if BPJS refuses, the cancellation stops with BPJS's message. `sep_deleted_at` records that it happened so a retry skips the delete, and `no_sep` is never nulled, which keeps an audit trail.
- **Finishing the exam requires exactly one primary diagnosis and vitals** (`FinishExam`). The SatuSehat dispatch happens in `DB::afterCommit` inside a try/catch, so a queue problem cannot turn a finished exam into an error.
- **A doctor only opens their own visits** (`Exam/Form::authorizeVisit`, by `practitioner.user_id`); admin and perawat see all.

## Interview questions

**Why not wrap SEP creation and the visit insert in one transaction?**
An external call cannot be rolled back, and the rollback would also erase the log row that proves the call happened. So the SEP goes first, then the transaction, and a failed save triggers a SEP delete. See `RegisterVisit::handle` and `compensate`.

**What if the SEP delete fails during compensation?**
It is caught and written with `Log::error`, with the SEP number; the integration log has the failed call. Nothing else can be done automatically, which is why the README and this note call it a gap.

**How is the queue number generated safely?**
`max(queue_number) + 1` per poli and date inside a transaction with `lockForUpdate()`, a unique index as the backstop, and one retry on `UniqueConstraintViolationException`.

**Why does Antrean not block registration?**
It is reporting, not a precondition. A failure is logged (visible on the integration page) and the clinic keeps working. SEP is different because the visit cannot be billed to BPJS without it.

**What does the mock check on a referral?**
Only that it exists (numbers starting with X do not). It cannot know whether the referral matches the patient or poli, so that mismatch is not caught. This is stated as a limitation.

**How is a doctor kept out of other doctors' patients?**
`Exam/Form::authorizeVisit` compares the visit's practitioner `user_id` with the logged-in user, in `mount()` and again before each edit.
