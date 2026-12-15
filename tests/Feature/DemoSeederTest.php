<?php

use App\Accounting\Reports\LedgerReports;
use App\Enums\StockMovementType;
use App\Enums\SyncStatus;
use App\Enums\VisitStatus;
use App\Models\BpjsClaimSettlement;
use App\Models\JournalEntry;
use App\Models\Medicine;
use App\Models\SatuSehatSync;
use App\Models\StockMovement;
use App\Models\Visit;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;

afterEach(fn () => Carbon::setTestNow());

it('demo seeder produces a balanced ledger and visits in every status', function () {
    $this->seed(DatabaseSeeder::class);

    $tb = app(LedgerReports::class)->trialBalance(today());
    expect($tb['total_debit'])->toBeGreaterThan(0)->and($tb['total_debit'])->toBe($tb['total_credit']);

    $present = Visit::pluck('status')->unique()->map(fn ($s) => $s->value)->sort()->values()->all();
    $all = collect(VisitStatus::cases())->map(fn ($s) => $s->value)->sort()->values()->all();
    expect($present)->toBe($all);

    expect(SatuSehatSync::where('status', SyncStatus::Failed)->exists())->toBeTrue()
        ->and(SatuSehatSync::where('status', SyncStatus::Success)->exists())->toBeTrue();

    // A past month of BPJS claims was settled, and the demo does not leave the test clock frozen.
    expect(BpjsClaimSettlement::count())->toBeGreaterThanOrEqual(1)
        ->and(Carbon::hasTestNow())->toBeFalse();

    // Stock exists before the first sale: the opening journal is not later than the earliest visit,
    // and the inventory account never goes negative at the end of any covered month.
    $opening = JournalEntry::where('source_key', 'opening-stock')->sole();
    expect($opening->date->toDateString())->toBeLessThanOrEqual(Visit::min('visit_date'));
    $reports = app(LedgerReports::class);
    for ($day = Carbon::parse(Visit::min('visit_date')); $day->lte(today()); $day->addDay()) {
        $row = collect($reports->trialBalance($day->copy())['rows'])->firstWhere('code', '1301');
        expect(($row['debit'] ?? 0) - ($row['credit'] ?? 0))->toBeGreaterThanOrEqual(0);
    }

    // Visits are spread over about two weeks.
    expect(Visit::min('visit_date'))->toBeLessThan(today()->subDays(10)->toDateString());
});

it('demo seeder is safe to run again and keeps stock tied to its movements', function () {
    $this->seed(DatabaseSeeder::class);
    $stock = Medicine::orderBy('id')->pluck('stock', 'id')->all();
    $visits = Visit::count();
    $entries = JournalEntry::count();

    $this->seed(DemoSeeder::class);

    expect(Medicine::orderBy('id')->pluck('stock', 'id')->all())->toBe($stock)
        ->and(Visit::count())->toBe($visits)
        ->and(JournalEntry::count())->toBe($entries)
        ->and(JournalEntry::where('source_key', 'opening-stock')->count())->toBe(1);

    // One opening movement per medicine, and every stock equals the sum of its movements.
    expect(StockMovement::where('type', StockMovementType::Opening)->count())->toBe(Medicine::count());
    foreach (Medicine::all() as $medicine) {
        expect($medicine->stock)->toBe((int) StockMovement::where('medicine_id', $medicine->id)->sum('quantity'));
    }
});

it('demo seeder writes only the settings the app reads', function () {
    $this->seed(DatabaseSeeder::class);

    expect(App\Models\Setting::pluck('key')->sort()->values()->all())->toBe(['admin_fee', 'clinic_name']);
});
