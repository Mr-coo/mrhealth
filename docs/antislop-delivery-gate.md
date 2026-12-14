# antislop Delivery Gate: MrHealth

Mode: antislop **during** (session choice, 2026-12-14). Full report: all four blocks.
Scope: every screen of the Laravel 12 + Livewire 3 app (login, dashboard, patients, registration, queue, exam, pharmacy, cashier, BPJS claims, accounting, integration, master data, error pages).

**Design Read (declared before generation, spec section 9):** internal clinic operations tool for clinic staff using it all day, in a calm, dense, utilitarian language, dial **ENERGY 1 / RHYTHM 1 / MOTION 1**.

## How this was verified

- The app ran locally: `php artisan migrate:fresh --seed` on MySQL 8 (DemoSeeder drives about two weeks of visits through the real actions), `npm run build`, `php artisan serve`, and `php artisan queue:work` for the SatuSehat sync jobs. Both integrations ran in mock mode.
- The click-through used Claude in Chrome. After login, the extension's pointer and keyboard input stopped reaching the tab. The rest of the pass therefore drove the UI with DOM events that Livewire and Alpine handle: `element.click()`, `input`/`change` events, and `KeyboardEvent('keydown', {key: 'Escape'})`. Screenshots were used for the visual checks.
- So "clicked" below means a dispatched DOM event, not a physical mouse click. Login and the first form submit were done with real extension clicks and typing.
- The automated suite (Pest, 290+ tests) covers the same behaviours server-side, including authorization for every role.

The first pass found defects D1 to D7 (theme-toggle accessible name, English default pagination, horizontal scroll at 375px, small tap targets, English default error pages, and a dashboard count that did not match its destination). Fixes were made in source and then re-verified in the browser. The re-run results are recorded below. One reported defect (D2, loading labels in accessible names) was a false positive from the browser tool. Its first "fix" hid the loading labels permanently. That was caught and reverted, and a guard test now prevents it.

## Click-through record (R-35)

| Element | Action | Result |
|---|---|---|
| Login, empty submit | submit | "Email wajib diisi." and "Kata sandi wajib diisi." under the fields |
| Login, demo admin | submit | redirect to /dashboard |
| /login while signed in | navigate | redirect to /dashboard |
| Every sidebar item and tab row (19 routes, admin) | fetch + navigate | all 200, no error text, no em dash in the HTML |
| Registration, patient search "Malika" | input | live result list, select shows RM, NIK and BPJS numbers |
| Cek Kepesertaan | click | peserta panel: name, card, KELAS II, AKTIF (mock VClaim) |
| Poli select | change | doctor list filtered to that poli |
| Pembayaran BPJS | change | "Nomor rujukan" field appears, marked required |
| Rujukan X0001 | submit | "Data rujukan tidak ditemukan" |
| Valid rujukan | submit | "Pasien terdaftar. Nomor antrean: INT-004" + "Lihat antrean hari ini" |
| Queue | view | SEP number per BPJS visit; "SEP dihapus 14 Des 2026 10:30" on the cancelled one; Batalkan only on Terdaftar rows |
| Exam, Mulai periksa | click | status changes to Sedang diperiksa |
| Selesaikan pemeriksaan without diagnosis | click | "Tetapkan tepat satu diagnosis utama sebelum menyelesaikan pemeriksaan." |
| Vitals, SOAP | submit | saved |
| ICD-10 search "I10" | input + pick option | diagnosis listed with "Utama" |
| Tambah tindakan, Tambah obat | submit | rows listed |
| Selesaikan pemeriksaan | click | back to worklist, visit removed |
| Pharmacy, Serahkan obat | click | "Obat diserahkan dan stok diperbarui."; stock 340 to 330 |
| Cashier, Buat tagihan | click | invoice page; header "Malika Mandasari M.Pd · Penyakit Dalam · 14 Desember 2026"; total 94.000 |
| Tutup sebagai klaim BPJS | click | "Tagihan ditutup sebagai klaim BPJS."; status Diklaim ke BPJS |
| Accounting journal | view | JU-202612-0077: Dr 1201 94.000 / Cr 4101, 4102, 4103; trial balance 12.003.000 = 12.003.000 |
| SatuSehat sync | queue worker | new visit sent 12 of 12 resources |
| "Hanya yang gagal" | toggle | one failed visit (unknown NIK), message "Tidak ada yang terkirim. Pasien belum terdaftar di SatuSehat" |
| Kirim ulang | click | "Sinkronisasi dijadwalkan ulang..."; job re-ran |
| Integrasi, Uji koneksi x2 | click | "Koneksi BPJS berhasil: OK", "Token SatuSehat berhasil diambil." |
| Log API, Detail | click | dialog opens, focus on Tutup, pretty-printed JSON; Escape closes |
| Theme toggle | click x2 | html.dark toggles, label "Ganti tema: Gelap" / "Ganti tema: Terang", choice persists after reload |
| Mobile Menu (narrow window) | click, Escape, click x2 | aria-expanded true/false, 11-link panel shows/hides |
| User menu | open, Escape (from summary), outside click | closes in both cases |
| Kasir role | sign in | nav shows Dasbor and Kasir only; /accounting, /integration, /exam, /pharmacy, /master, /patients return 403 |
| 403 as kasir | navigate | Bahasa page "Akses ditolak", "Kembali ke beranda" link, no exception text |
| Unknown URL | navigate | Bahasa page "Halaman tidak ditemukan", "Kembali ke beranda" |
| Console | read after the pass (errors only) | no errors from the app; the only entry came from an unrelated browser extension's content script |

## Block 1: Hard Gate

| Rule | Result | Evidence |
|---|---|---|
| R-02 em dash | PASS | `grep -rl "—" resources/views resources/js resources/css lang` finds nothing; HTML of all 19 routes checked |
| R-03 mobile | PASS (after fix D4, D5) | At 375px: horizontal scroll 0 on /queue, /cashier, /integration/satusehat, /integration/logs, /master/medicines, /pharmacy/stock, /accounting/journals and /dashboard. Before the fix, /integration/logs scrolled +578px: a sr-only caption escaped the unpositioned `overflow-x-auto` wrapper, now `relative`. Standalone links are `min-h-11`; pagination targets are 44px |
| R-17 data and numbers | PASS | Every number is a database value (dashboard counts, revenue from the ledger, stock); fresh-database empty states show text, never "0" tiles (DashboardTest) |
| R-18 testimonials | PASS | None exist |
| R-23 assets | PASS | Text wordmark "MrHealth" agreed with the owner; no logo, avatar or illustration was generated |
| R-24 navigation | PASS | Sidebar built from `Navigation` with role filters; every item is a real route the role can open (kasir check above) |
| R-25 contrast | PASS | Token pairs (antislop contrast checker) listed under "Contrast" below, lowest 5.42:1. A DOM scan of computed text against its nearest opaque background on dashboard, queue, invoice, exam, balance sheet and stock pages found 0 failures in light and dark, after the default pagination view was replaced (D3) |
| R-26 interactive elements | PASS | Every control in the record above produced its action; no placeholder controls |
| R-27 UI states | PASS | Each data view has empty text, a `wire:loading` status ("Memuat ...") and an error state ("Data tidak dapat dimuat"), covered by tests. Loading labels are confirmed displayable (the D2 revert) |
| R-28 FAQ | PASS | None exists |
| R-32 keyboard | PASS | `:focus-visible` 2px brand outline (brand-300 in dark); no `outline: none`; dialog and menus close on Escape; skip link "Lewati ke konten utama" |
| R-33 no patch scripts | PASS | Dark mode is a class variant (`@custom-variant dark`) plus tokens in `app.css`; no rewrite scripts in the repo |
| R-34 both themes | PASS | Light and dark verified on every screen in the record; contrast pairs pass in both |
| R-35 run and click-through | PASS | See the click-through record, including the DOM-event method note |
| R-36 fabricated claims | PASS | No security, compliance or performance claims in the UI; the integration mode (mock or sandbox) is shown on the Integrasi page and in the footer |
| R-37 direction | PASS | Direction agreed with the owner (spec section 9); dials declared |
| R-38 real content | PASS | Demo data is created by the seeder through the app's own actions; demo people are Faker names, not claimed as real patients; no ghost links |
| R-39 semantics | PASS | `lang="id"`, unique `<title>` per page, header/nav/main/footer landmarks, one h1 per page, visible labels on every field, `cursor: pointer` on interactive elements including labels wrapping checkboxes, theme toggle name equals its visible text, reduced-motion rule in `app.css` |
| R-40 performance mechanisms | PASS | No `<img>`, `<video>` or `<iframe>`; no third-party scripts; the head theme script is a small inline script so the theme is set before paint; no performance numbers reported (not measured) |

## Block 2: Purpose-Gate

| Rule | Result | Reason written |
|---|---|---|
| R-01 gradients/glow | PASS | None used |
| R-04 icons | PASS | No icon set; actions are text buttons, because the staff read the labels faster than glyphs in a dense tool |
| R-06 typography | PASS | IBM Plex Sans: a plain, technical voice suited to clinical records, with tabular figures for record numbers, codes and money. No monospace display type, no tracked uppercase labels |
| R-07 background | PASS | Flat paper surface, no pattern |
| R-08 arrows | PASS | None on buttons |
| R-09 badges | PASS | Badges only for real statuses (visit status, invoice status, sync result, integration mode) |
| R-10 glass | PASS | None |
| R-12 shadow | PASS | Shadow only on floating layers that sit above content: the user menu (shadow-md), the ICD-10 option list (shadow-md) and the log detail dialog (shadow-lg) |
| R-13 glow | PASS | None |
| R-14 cards | PASS | Tables and lists, not card grids; the two integration panels are cards because each groups one service's mode, last call and test button |
| R-19 animation | PASS | MOTION 1: colour transitions on hover only; `prefers-reduced-motion` disables them |
| R-22 illustrations | PASS | None |

## Block 3: Liveliness

| Check | Result | Evidence |
|---|---|---|
| Dials set | YES | ENERGY 1 / RHYTHM 1 / MOTION 1 |
| Output matches dials | YES | Calm palette, uniform table rhythm on purpose (a staff tool where predictability is the point), hover-only motion |
| One focal point per screen | YES | Dashboard: today's queue by poli. Registration: the patient search. Exam: the patient header and SOAP. Invoice: the line table and total |
| Structural whitespace | YES | Sections separated by spacing, not boxes; dense tables keep 44px rows |
| One deliberate accent | YES | Amber only for attention states: low or insufficient stock (stock, master medicines, pharmacy queue), failed API calls and failed SatuSehat syncs, reversed journals |
| Identity motif | YES | Deep teal-green on warm paper with Plex Sans and tabular numbers; record codes (RM-000035, INT-004, JU-202612-0077) set in tabular figures act as the typographic voice |
| Design Read declared | YES | Spec section 9, quoted at the top |

## Block 4: Craftsmanship and Quality Locks

| Check | Result | Evidence |
|---|---|---|
| C-1 intentionality | PASS | Choices are recorded with reasons in spec section 9 and this report |
| C-2 functional completeness | PASS | Click-through record |
| C-3 content-driven composition | PASS | Screens follow the clinic flow (registration, exam, pharmacy, cashier, accounting); no marketing sections |
| C-4 resilience | PASS | Empty, loading and error states; both themes; 375px and desktop; keyboard |
| C-5 evidence over claims | PASS | No claims; integration mode is shown in the UI |
| R-05 layout | PASS | Sidebar + content, no landing-page template |
| R-11 radius | PASS | One radius (`rounded-md`) for controls and containers, `rounded-sm` for badges; nothing pill-shaped |
| R-15 CTAs | PASS | Specific verbs: Daftarkan, Mulai periksa, Selesaikan pemeriksaan, Serahkan obat, Buat tagihan, Tutup sebagai klaim BPJS, Kirim ulang, Uji koneksi |
| R-16 buzzwords | PASS | None |
| R-20 identity | PASS | Swapping the name leaves a recognisably clinical, teal-on-paper Bahasa tool |
| R-21 dark mode | PASS | Light default with a working toggle (owner decision); the OS preference is used until the user chooses |
| R-29 palette | PASS | Teal + warm neutrals + amber; red only for errors and danger actions |
| R-30 no clone | PASS | Not modelled on any named product |
| R-31 reasons | PASS | Written above |

## Contrast (antislop contrast checker, WCAG AA)

| Pair | Light | Dark |
|---|---|---|
| fg on surface | 14.86 | 15.65 |
| muted on sunken / raised | 5.42 | 7.17 (raised), 8.20 (sunken) |
| on-primary on primary (buttons) | 7.93 | 8.58 |
| primary/link on sunken / raised | 6.84 | 8.96 |
| on-tint on tint (active nav) | 8.24 | 8.31 |
| warn text on warn fill (amber) | 6.37 | 9.61 |
| danger on surface / raised | 6.10 | 5.93 |
| on-danger on danger | 6.47 | 6.95 |

All pairs pass AA for normal text (4.5:1).

## Result

All four blocks pass. No FAIL lines remain.
