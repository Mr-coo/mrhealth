<?php

use App\Actions\Billing\BuildInvoice;
use App\Actions\Pharmacy\DeclinePrescription;
use App\Enums\VisitStatus;
use App\Livewire\Exam\Worklist;
use App\Livewire\Pharmacy\Queue as PharmacyQueue;
use App\Livewire\Registration\Queue as RegistrationQueue;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\StockMovement;
use App\Models\Visit;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
});

it('admin cancels a diperiksa visit from the queue while pendaftaran cannot', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);

    Livewire::actingAs(billingUser('pendaftaran'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)->set('reason', 'Pasien pulang')->call('cancel')
        ->assertHasErrors('visit');
    expect($visit->fresh()->status)->toBe(VisitStatus::Diperiksa);

    Livewire::actingAs(billingUser('admin'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)->set('reason', 'Pasien pulang')->call('cancel')
        ->assertHasNoErrors();
    expect($visit->fresh()->status)->toBe(VisitStatus::Batal);
});

it('admin cancels a farmasi visit from the queue and its prescription is cancelled', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $rx = Prescription::create(['visit_id' => $visit->id]);

    Livewire::actingAs(billingUser('admin'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)->set('reason', 'Pasien pulang')->call('cancel')->assertHasNoErrors();

    expect($visit->fresh()->status)->toBe(VisitStatus::Batal)->and($rx->fresh()->status)->toBe('cancelled');
});

it('the queue does not cancel a visit that already has an invoice', function () {
    $visit = readyVisit();
    (new BuildInvoice)->handle($visit);

    Livewire::actingAs(billingUser('admin'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)->set('reason', 'x')->call('cancel')->assertHasErrors('visit');

    expect($visit->fresh()->status)->toBe(VisitStatus::SelesaiPeriksa);
});

it('the earlier-days section lists unfinished visits from yesterday for admin only', function () {
    Visit::factory()->create([
        'status' => VisitStatus::Diperiksa, 'visit_date' => today()->subDay(),
        'patient_id' => Patient::factory()->create(['name' => 'Kemarin Pasien']),
    ]);
    Visit::factory()->create([
        'status' => VisitStatus::Dibayar, 'visit_date' => today()->subDay(),
        'patient_id' => Patient::factory()->create(['name' => 'Sudah Bayar']),
    ]);

    Livewire::actingAs(billingUser('admin'))->test(RegistrationQueue::class)
        ->assertSee('Kunjungan belum selesai dari hari sebelumnya')->assertSee('Kemarin Pasien')->assertDontSee('Sudah Bayar');

    Livewire::actingAs(billingUser('pendaftaran'))->test(RegistrationQueue::class)
        ->assertDontSee('Kunjungan belum selesai dari hari sebelumnya')->assertDontSee('Kemarin Pasien');
});

it('admin cancels an earlier-days visit from the section', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa, 'visit_date' => today()->subDays(2)]);

    Livewire::actingAs(billingUser('admin'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)->set('reason', 'Tidak dilanjutkan')->call('cancel')->assertHasNoErrors();

    expect($visit->fresh()->status)->toBe(VisitStatus::Batal);
});

it('a declined prescription sends the visit to selesai_periksa with no stock or journal change', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $service = App\Models\MedicalService::factory()->create(['price' => 75000]);
    $visit->procedures()->create(['medical_service_id' => $service->id, 'price' => 75000]);
    $medicine = Medicine::factory()->create(['stock' => 10]);
    $rx = Prescription::create(['visit_id' => $visit->id]);
    $rx->items()->create(['medicine_id' => $medicine->id, 'quantity' => 2, 'dose' => '3 x 1', 'unit_price' => 5000, 'unit_cost' => 2000]);

    (new DeclinePrescription)->handle($rx, 'Pasien tidak mau menebus', billingUser('farmasi'));

    expect($rx->fresh()->status)->toBe('cancelled')
        ->and($visit->fresh()->status)->toBe(VisitStatus::SelesaiPeriksa)
        ->and($medicine->fresh()->stock)->toBe(10)
        ->and(StockMovement::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0);

    $invoice = (new BuildInvoice)->handle($visit->fresh());
    expect($invoice->items()->where('kind', 'medicine')->count())->toBe(0)
        ->and($invoice->items()->where('kind', 'service')->count())->toBe(1)
        ->and($invoice->items()->where('kind', 'admin')->count())->toBe(1);
});

it('declining needs a reason and a pending prescription at the pharmacy', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $rx = Prescription::create(['visit_id' => $visit->id]);
    $by = billingUser('farmasi');

    expect(fn () => (new DeclinePrescription)->handle($rx, '  ', $by))->toThrow(ValidationException::class);

    (new DeclinePrescription)->handle($rx, 'Tidak diambil', $by);
    expect(fn () => (new DeclinePrescription)->handle($rx, 'Lagi', $by))->toThrow(ValidationException::class);
});

it('farmasi declines from the pharmacy queue and kasir gets 403', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $rx = Prescription::create(['visit_id' => $visit->id]);
    $rx->items()->create(['medicine_id' => Medicine::factory()->create()->id, 'quantity' => 1, 'dose' => '1 x 1', 'unit_price' => 1000, 'unit_cost' => 500]);

    Livewire::actingAs(billingUser('kasir'))->test(PharmacyQueue::class)->assertForbidden();

    $user = billingUser('farmasi');
    $test = Livewire::actingAs($user)->test(PharmacyQueue::class)
        ->call('startDecline', $rx->id)->set('declineReason', '')->call('decline')->assertHasErrors('declineReason');
    expect($rx->fresh()->status)->toBe('pending');

    $test->set('declineReason', 'Pasien tidak mengambil')->call('decline')->assertHasNoErrors();
    expect($rx->fresh()->status)->toBe('cancelled')->and($visit->fresh()->status)->toBe(VisitStatus::SelesaiPeriksa);

    $other = Prescription::create(['visit_id' => Visit::factory()->create(['status' => VisitStatus::Farmasi])->id]);
    $test2 = Livewire::actingAs($user)->test(PharmacyQueue::class)->call('startDecline', $other->id)->set('declineReason', 'x');
    $user->syncRoles(['kasir']);
    $test2->call('decline')->assertForbidden();
    expect($other->fresh()->status)->toBe('pending');
});

it('the exam worklist shows an earlier diperiksa visit with its date', function () {
    $visit = Visit::factory()->create([
        'status' => VisitStatus::Diperiksa, 'visit_date' => today()->subDay(),
        'patient_id' => Patient::factory()->create(['name' => 'Kemarin Pasien']),
    ]);
    Visit::factory()->create([
        'status' => VisitStatus::Terdaftar, 'visit_date' => today()->subDay(),
        'patient_id' => Patient::factory()->create(['name' => 'Tidak Datang']),
    ]);

    Livewire::actingAs(billingUser('admin'))->test(Worklist::class)
        ->assertSee('Kemarin Pasien')->assertSee('13 Des 2026')->assertDontSee('Tidak Datang');
});
