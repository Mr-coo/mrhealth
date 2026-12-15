# Pharmacy and cashier

## What it does

Pharmacy: a queue of prescriptions in status `farmasi`; dispensing lowers stock, writes stock movements and posts the cost journal. Purchases restock medicine and post the purchase journal. The stock page shows levels against `min_stock`.

Cashier: builds one invoice per visit from procedures, dispensed medicines and the admin fee setting. A `umum` invoice is paid in cash or by transfer. A `bpjs` invoice is closed as a claim, which becomes a receivable. A separate form records what BPJS paid for a month. Invoices have a print view.

## Main files

- `app/Actions/Pharmacy/DispensePrescription.php`, `ReceivePurchase.php`.
- `app/Actions/Billing/BuildInvoice.php`, `PayInvoice.php`, `CloseBpjsInvoice.php`, `SettleBpjsClaim.php`.
- `app/Actions/Clinic/CancelVisit.php`: reverses journals and returns stock.
- `app/Livewire/Pharmacy/Queue.php`, `Purchases.php`, `Stock.php`; `app/Livewire/Cashier/Queue.php`, `InvoiceShow.php`, `BpjsSettlements.php`.
- `app/Models/StockMovement.php`, `Invoice.php`, `Payment.php`, `BpjsClaimSettlement.php`.
- `tests/Feature/Pharmacy/PharmacyTest.php`, `tests/Feature/Billing/BillingTest.php`, `tests/Feature/Clinic/CancelVisitTest.php`.

## Key decisions

- **Stock changes only through movements.** A medicine is created with stock 0 and the master form shows stock read-only. `DispensePrescription`, `ReceivePurchase` and `CancelVisit` are the only writers, and each writes a `StockMovement` (opening, purchase, dispense, reversal). The ledger and the stock can therefore be reconciled.
- **Deadlock-safe locking.** Every action that touches several medicines locks them with `orderBy('id')->lockForUpdate()`, and dispensing checks every line before changing any, so a short stock refuses the whole prescription.
- **Dispense posts the cost, not the price.** `AutoJournal::forDispense` debits HPP Obat and credits Persediaan Obat at the stored `unit_cost`, taken from the prescription item at the time.
- **One invoice per visit.** `BuildInvoice` returns the existing invoice if there is one, runs under lock and has a unique index on `visit_id`.
- **BPJS patients pay nothing.** `CloseBpjsInvoice` moves the visit to `klaim_bpjs` and posts Dr Piutang BPJS, Cr revenue. `SettleBpjsClaim` later posts Dr Bank, Cr Piutang BPJS, and any shortfall or surplus goes to the account Selisih Klaim BPJS.
- **Cancellation reverses, never edits.** `CancelVisit` posts a reversing entry for each journal of the prescription, invoice and payment, dated in the open period (`JournalPoster::postingDate`), and returns dispensed stock through `reversal` movements. A claim already settled cannot be cancelled.
- **Uncollected medicine has its own exit.** `DeclinePrescription` (reason required, under lock, same status guards as dispensing) cancels the prescription and moves the visit from `farmasi` to `selesai_periksa`. No stock movement and no journal, because nothing was dispensed. `BuildInvoice` bills only dispensed medicine, so the invoice holds services and the admin fee.
- **Cost price is the latest purchase price.** Not a moving average, so inventory value can drift after a price change (listed in the README limitations).
- **Admin fee is a setting** (`admin_fee`, default 10000), read as an integer when the invoice is built.

## Interview questions

**How do you prevent selling stock you do not have?**
`DispensePrescription` locks the medicine rows, sums the needed quantity per medicine (the same medicine may appear on two lines) and throws a validation error before it changes anything if any stock is short.

**Why can the stock not be edited on the medicine form?**
So stock and ledger cannot drift apart. Every change has a movement row with a type, quantity and unit cost, and most also have a journal.

**What does a BPJS visit post, step by step?**
Dispense: Dr HPP Obat, Cr Persediaan Obat. Invoice closed as claim: Dr Piutang BPJS, Cr Pendapatan Jasa, Obat and Administrasi. Settlement: Dr Bank (amount paid), Dr or Cr Selisih Klaim BPJS (difference), Cr Piutang BPJS (amount claimed). See `AutoJournal`.

**What happens if a paid, dispensed visit is cancelled?**
Journals of the prescription, invoice and payment each get a reversing entry, stock returns by reversal movements, the invoice and prescription become `cancelled` and the visit `batal`. All in one transaction.

**How is the invoice total computed?**
`quantity * unit_price` per item, summed, with prices copied onto the invoice items at creation so later price changes do not alter past invoices.

**What stops two cashiers paying the same invoice?**
`PayInvoice` re-reads the invoice with `lockForUpdate()` and refuses anything not `open`.
