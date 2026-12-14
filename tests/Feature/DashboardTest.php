<?php

use App\Enums\SyncStatus;
use App\Enums\VisitStatus;
use App\Livewire\Dashboard;
use App\Models\Diagnosis;
use App\Models\Icd10;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Poli;
use App\Models\Prescription;
use App\Models\SatuSehatSync;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
});

function dashUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function dash(string $role = 'admin')
{
    return Livewire::actingAs(dashUser($role))->test(Dashboard::class);
}

it('shows today\'s visits per poli and per status', function () {
    $dalam = Poli::factory()->create(['name' => 'Penyakit Dalam']);
    $anak = Poli::factory()->create(['name' => 'Anak']);
    Visit::factory()->count(2)->create(['poli_id' => $dalam->id, 'status' => VisitStatus::Terdaftar]);
    Visit::factory()->create(['poli_id' => $dalam->id, 'status' => VisitStatus::Diperiksa]);
    Visit::factory()->create(['poli_id' => $anak->id, 'status' => VisitStatus::Terdaftar]);
    Visit::factory()->create(['poli_id' => $anak->id, 'status' => VisitStatus::Terdaftar, 'visit_date' => today()->subDay()]);

    $component = dash('kasir');

    $component->assertSee('Penyakit Dalam')->assertSee('Anak')
        ->assertViewHas('queue', function (array $queue) {
            $byPoli = collect($queue)->keyBy('poli');

            return $byPoli['Penyakit Dalam']['total'] === 3
                && $byPoli['Penyakit Dalam']['statuses']['Terdaftar'] === 2
                && $byPoli['Penyakit Dalam']['statuses']['Sedang diperiksa'] === 1
                && $byPoli['Anak']['total'] === 1;
        });
});

it('revenue this month equals the income statement total revenue', function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $kasir = dashUser('kasir');
    (new App\Actions\Billing\PayInvoice)->handle((new App\Actions\Billing\BuildInvoice)->handle(readyVisit()), 'cash', $kasir);

    $expected = (new App\Accounting\Reports\LedgerReports)
        ->incomeStatement(now()->startOfMonth(), now()->endOfMonth())['total_revenue'];

    expect($expected)->toBeGreaterThan(0);
    dash('admin')->assertViewHas('revenue', $expected)
        ->assertSee('Rp '.number_format($expected, 0, ',', '.'));
    dash('akuntansi')->assertViewHas('revenue', $expected);
    dash('kasir')->assertViewHas('revenue', null);
    Carbon::setTestNow();
});

it('top diagnoses this month are ordered by count and limited to five', function () {
    foreach (['A01' => 3, 'B02' => 2, 'C03' => 1, 'D04' => 1, 'E05' => 1, 'F06' => 1] as $code => $count) {
        Icd10::create(['code' => $code, 'name' => "Diagnosis $code"]);
        Visit::factory()->count($count)->create()->each(
            fn (Visit $v) => Diagnosis::create(['visit_id' => $v->id, 'icd10_code' => $code, 'is_primary' => true])
        );
    }
    // Last month does not count.
    $old = Visit::factory()->create(['visit_date' => today()->subMonths(2)]);
    Diagnosis::create(['visit_id' => $old->id, 'icd10_code' => 'F06']);
    Diagnosis::create(['visit_id' => $old->id, 'icd10_code' => 'B02']);

    dash('admin')->assertViewHas('diagnoses', function ($rows) {
        $rows = collect($rows);

        return $rows->count() === 5
            && $rows[0]['code'] === 'A01' && $rows[0]['total'] === 3 && $rows[0]['name'] === 'Diagnosis A01'
            && $rows[1]['code'] === 'B02' && $rows[1]['total'] === 2;
    });
});

it('failed sync count links to the integration page for admin only', function () {
    $visit = Visit::factory()->create();
    SatuSehatSync::create(['visit_id' => $visit->id, 'resource_type' => 'Encounter', 'status' => SyncStatus::Failed]);
    SatuSehatSync::create(['visit_id' => $visit->id, 'resource_type' => 'Condition', 'status' => SyncStatus::Success]);

    // A second failed row on the same visit still counts as one visit.
    SatuSehatSync::create(['visit_id' => $visit->id, 'resource_type' => 'Observation', 'status' => SyncStatus::Failed]);

    dash('admin')->assertViewHas('failedSyncs', 1)
        ->assertSeeHtml('href="'.route('integration.satusehat').'"');
    dash('kasir')->assertViewHas('failedSyncs', null)
        ->assertDontSeeHtml(route('integration.satusehat'));
});

it('shows each role only the sections it can open', function () {
    // Links appear next to non-zero counts, so give every section something to show.
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    Invoice::create(['visit_id' => $visit->id, 'number' => 'INV-9', 'payer' => 'umum', 'status' => 'open', 'total' => 1000]);
    $rx = Prescription::create(['visit_id' => $visit->id]);
    $low = Medicine::factory()->create(['stock' => 1, 'min_stock' => 5]);
    $rx->items()->create(['medicine_id' => $low->id, 'quantity' => 1, 'dose' => '3 x 1', 'unit_price' => 1000, 'unit_cost' => 500]);
    Visit::factory()->create();
    Visit::factory()->create(['status' => VisitStatus::SelesaiPeriksa]); // waits at the cashier

    $kasir = dash('kasir');
    $kasir->assertSeeHtml('href="'.route('cashier.queue').'"')
        ->assertDontSeeHtml(route('pharmacy.queue'))
        ->assertDontSeeHtml(route('exam.worklist'));

    dash('farmasi')->assertSeeHtml('href="'.route('pharmacy.queue').'"')
        ->assertSeeHtml('href="'.route('pharmacy.stock').'"')
        ->assertDontSeeHtml(route('cashier.queue'));

    dash('perawat')->assertSeeHtml('href="'.route('exam.worklist').'"')
        ->assertSeeHtml('href="'.route('registration.queue').'"');

    dash('akuntansi')->assertDontSeeHtml(route('registration.queue'));
});

it('counts open invoices today, pending prescriptions and low stock from the database', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::SelesaiPeriksa]);
    Invoice::create(['visit_id' => $visit->id, 'number' => 'INV-1', 'payer' => 'umum', 'status' => 'open', 'total' => 50000]);
    $paid = Visit::factory()->create();
    $yesterday = Visit::factory()->create();
    $old = Invoice::create(['visit_id' => $yesterday->id, 'number' => 'INV-0', 'payer' => 'umum', 'status' => 'open', 'total' => 50000]);
    $old->forceFill(['created_at' => now()->subDay()])->save();
    Invoice::create(['visit_id' => $paid->id, 'number' => 'INV-2', 'payer' => 'umum', 'status' => 'paid', 'total' => 50000]);

    $rxVisit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $rx = Prescription::create(['visit_id' => $rxVisit->id]);
    $medicine = Medicine::factory()->create(['stock' => 5, 'min_stock' => 10]);
    Medicine::factory()->create(['stock' => 50, 'min_stock' => 10]);
    $rx->items()->create(['medicine_id' => $medicine->id, 'quantity' => 1, 'dose' => '3 x 1', 'unit_price' => 1000, 'unit_cost' => 500]);

    dash('kasir')->assertViewHas('waitingPayment', 1);
    dash('farmasi')->assertViewHas('pendingPrescriptions', 1)->assertViewHas('lowStock', 1);
});

it('counts the worklist of the signed-in dokter only', function () {
    $dokter = dashUser('dokter');
    $mine = App\Models\Practitioner::factory()->create(['user_id' => $dokter->id]);
    Visit::factory()->create(['practitioner_id' => $mine->id]);
    Visit::factory()->create();

    Livewire::actingAs($dokter)->test(Dashboard::class)->assertViewHas('worklist', 1);
    dash('perawat')->assertViewHas('worklist', 2);
});

it('fresh database shows empty states, not zeros dressed as data', function () {
    foreach (['admin', 'kasir', 'farmasi', 'dokter', 'akuntansi'] as $role) {
        $html = dash($role)->assertSee('Belum ada kunjungan hari ini')->html();
        expect($html)->not->toMatch('/>\s*0\s*</');
    }

    dash('admin')->assertSee('Belum ada pendapatan bulan ini')
        ->assertSee('Belum ada diagnosis bulan ini')
        ->assertSee('Tidak ada sinkronisasi gagal');
    dash('kasir')->assertSee('Tidak ada kunjungan menunggu pembayaran');
    dash('farmasi')->assertSee('Tidak ada resep menunggu')->assertSee('Tidak ada obat di bawah stok minimum');
    dash('dokter')->assertSee('Tidak ada pasien menunggu');
});

it('shows the error state and no role sections when loading fails', function () {
    $this->app->bind(App\Accounting\Reports\LedgerReports::class, fn () => new class extends App\Accounting\Reports\LedgerReports
    {
        public function incomeStatement(Carbon $from, Carbon $to): array
        {
            throw new RuntimeException('db down');
        }
    });

    dash('admin')->assertSee('Data tidak dapat dimuat')
        ->assertDontSee('Antrean hari ini per poli')
        ->assertDontSee('Perlu ditindaklanjuti')
        ->assertDontSee('Diagnosis terbanyak');
});

it('renders through the route for every role', function () {
    foreach (['admin', 'pendaftaran', 'dokter', 'perawat', 'farmasi', 'kasir', 'akuntansi'] as $role) {
        $this->actingAs(dashUser($role))->get('/dashboard')->assertOk()->assertSee('Dasbor');
    }
});
