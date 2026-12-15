# Accounting

## What it does

A double-entry ledger. Journals are posted automatically by clinic documents (payment, BPJS invoice, dispense, purchase, BPJS settlement) and by hand. Reports: general ledger per account, trial balance, income statement, balance sheet (with a visible warning if it does not balance). Months can be closed, after which nothing can be posted into them.

## Main files

- `app/Accounting/JournalPoster.php`: `post()`, `reverse()`, `postingDate()`, validation.
- `app/Accounting/AutoJournal.php`: one method per business document.
- `app/Accounting/AccountCodes.php`: constants for the system accounts (for example `1201` Piutang BPJS Kesehatan, `5101` Harga Pokok Obat).
- `app/Accounting/PeriodCloser.php`: month locking. Closing a month freezes everything up to its end: auto journals dated in a frozen month fall forward to today, manual journals and purchases dated there are refused.
- `app/Accounting/Reports/LedgerReports.php`: all report queries.
- `app/Livewire/Accounting/*`: accounts, journals, journal form, ledger, trial balance, income statement, balance sheet, periods; `app/Http/Controllers/Accounting/PrintReport.php` for print views.
- `database/seeders/ChartOfAccountsSeeder.php`.
- `tests/Feature/Accounting/*`.

## Key decisions

- **Posted journals are never edited or deleted.** A correction is a reversing entry (`JournalPoster::reverse`): same lines with debit and credit swapped, linked through `reverses_id`, with a description naming the original. A reversal cannot be reversed and an entry can be reversed once. This keeps the audit trail intact.
- **A reversal is dated in an open period.** `postingDate()` returns the wanted date if its month is open, otherwise today. So cancelling a visit paid in a closed month never writes into the closed month.
- **Idempotent through `source_key`.** Each automatic journal carries a key such as `payment:12` or `dispense:7`. `JournalPoster::write` returns the existing entry if the key exists, and a unique index backs it up. Calling the auto-journal twice for one document posts once, and a race on the index is retried once.
- **Validation before writing.** Not closed, at least two lines, each line exactly one side with a positive amount, total debit equals total credit, every account exists and is active. Failures raise an `AccountingException` subtype with an Indonesian message.
- **Entry numbers** are `JU-YYYYMM-0001`, computed under `lockForUpdate()` with a unique index.
- **Closing is sequential.** `PeriodCloser::close` refuses the current or a future month, and any month while an earlier month that has entries is still open.
- **Zero lines are dropped** in `AutoJournal::post` (a free admin fee, a settlement paid in full); a document that totals zero posts nothing.
- **Balance sheet current earnings** are computed from revenue minus expense accounts (not closed into equity), so the sheet balances without a year-end close, and `balanced` is checked in the code (`LedgerReports::balanceSheet`) and shown as a warning in the view.
- **System accounts cannot be deactivated** from the accounts screen, because automatic posting depends on them.

## Interview questions

**How do you make sure the books balance?**
`JournalPoster::validate` refuses an entry unless debit equals credit, at least two lines, one side per line. Reports sum the same lines, so the trial balance totals match by construction. `ReportsTest` and `AutoJournalTest` assert it after full flows, and the balance sheet warns when assets differ from liabilities plus equity plus current earnings.

**Why reverse instead of edit?**
An accountant must be able to see what was posted and what corrected it. Editing would also change past reports. A reversal is itself a posted entry with the same checks.

**What does idempotent mean here and why does it matter?**
Retrying an action (a double click, a retry after a timeout) must not double-count revenue. The `source_key` unique index makes the second call return the first entry. See `JournalPosterTest` "posts only once per source key".

**How does period closing interact with cancellations?**
Posting into a closed month throws `ClosedPeriodException`. Cancellation uses `postingDate()` so the reversal lands today instead. The cost is that a closed month's revenue is corrected in a later month, which is also how it is usually done.

**Walk through the journals for one umum visit with medicine.**
Dispense: Dr 5101 HPP Obat, Cr 1301 Persediaan Obat at cost. Payment: Dr Kas (or Bank for a transfer) for the invoice total, Cr Pendapatan Jasa Medis, Pendapatan Obat and Pendapatan Administrasi by item kind. See `AutoJournal`.

**What is not covered?**
Tax, depreciation, accruals beyond what the flows post, multi-currency, and a year-end close into retained earnings.
