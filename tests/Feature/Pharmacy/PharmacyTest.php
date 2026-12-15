<?php

use App\Actions\Pharmacy\DispensePrescription;
use App\Actions\Pharmacy\ReceivePurchase;
use App\Enums\StockMovementType;
use App\Enums\VisitStatus;
use App\Livewire\Pharmacy\Purchases;
use App\Livewire\Pharmacy\Queue;
use App\Livewire\Pharmacy\Stock;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]); // dispense and purchase post journals
});

function pharmUser(string $role = 'farmasi'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/** @param array<int, array{0: Medicine, 1: int}> $lines */
function pendingRx(array $lines): Prescription
{
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $rx = Prescription::create(['visit_id' => $visit->id]);
    foreach ($lines as [$medicine, $qty]) {
        $rx->items()->create([
            'medicine_id' => $medicine->id, 'quantity' => $qty, 'dose' => '3 x 1',
            'unit_price' => $medicine->sell_price, 'unit_cost' => $medicine->cost_price,
        ]);
    }

    return $rx;
}

it('dispensing reduces stock and records movements', function () {
    $a = Medicine::factory()->create(['stock' => 10, 'cost_price' => 700]);
    $b = Medicine::factory()->create(['stock' => 5, 'cost_price' => 1200]);
    $rx = pendingRx([[$a, 4], [$b, 5]]);
    $by = pharmUser();

    $done = (new DispensePrescription)->handle($rx, $by);

    expect($done->status)->toBe('dispensed')->and($done->dispensed_by)->toBe($by->id)->and($done->dispensed_at)->not->toBeNull();
    expect($a->fresh()->stock)->toBe(6)->and($b->fresh()->stock)->toBe(0);
    expect($rx->visit->fresh()->status)->toBe(VisitStatus::SelesaiPeriksa);

    $movement = StockMovement::where('medicine_id', $a->id)->sole();
    expect($movement->type)->toBe(StockMovementType::Dispense)
        ->and($movement->quantity)->toBe(-4)
        ->and($movement->unit_cost)->toBe(700)
        ->and($movement->source_type)->toBe(Prescription::class)
        ->and($movement->source_id)->toBe($rx->id);
});

it('refuses to dispense beyond stock', function () {
    $ok = Medicine::factory()->create(['stock' => 10]);
    $short = Medicine::factory()->create(['name' => 'Amoxicillin 500 mg', 'stock' => 3]);
    $rx = pendingRx([[$ok, 2], [$short, 5]]);

    try {
        (new DispensePrescription)->handle($rx, pharmUser());
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['stock'][0])->toContain('Amoxicillin 500 mg');
    }

    expect($short->fresh()->stock)->toBe(3)->and($ok->fresh()->stock)->toBe(10);
    expect(StockMovement::count())->toBe(0);
    expect($rx->fresh()->status)->toBe('pending');
});

it('a prescription cannot be dispensed twice', function () {
    $m = Medicine::factory()->create(['stock' => 10]);
    $rx = pendingRx([[$m, 2]]);
    (new DispensePrescription)->handle($rx, pharmUser());

    expect(fn () => (new DispensePrescription)->handle($rx, pharmUser()))->toThrow(ValidationException::class);
    expect($m->fresh()->stock)->toBe(8)->and(StockMovement::count())->toBe(1);
});

it('receiving a purchase increases stock and updates cost price', function () {
    $m = Medicine::factory()->create(['stock' => 10, 'cost_price' => 500]);
    $by = pharmUser();

    $purchase = (new ReceivePurchase)->handle('PT Kimia Sehat', today(), 'credit', [
        ['medicine_id' => $m->id, 'quantity' => 20, 'unit_cost' => 650],
    ], $by);

    expect($purchase->total)->toBe(13000)->and($purchase->payment)->toBe('credit')->and($purchase->received_by)->toBe($by->id);
    expect($purchase->items)->toHaveCount(1);
    expect($m->fresh()->stock)->toBe(30)->and($m->fresh()->cost_price)->toBe(650);

    $movement = StockMovement::sole();
    expect($movement->type)->toBe(StockMovementType::Purchase)
        ->and($movement->quantity)->toBe(20)->and($movement->unit_cost)->toBe(650)
        ->and($movement->source_type)->toBe($purchase::class)->and($movement->source_id)->toBe($purchase->id);
});

it('rejects invalid purchase input without changing stock', function () {
    $m = Medicine::factory()->create(['stock' => 10]);
    $bad = [
        [[['medicine_id' => $m->id, 'quantity' => 0, 'unit_cost' => 500]], 'cash'],
        [[['medicine_id' => $m->id, 'quantity' => 1, 'unit_cost' => 0]], 'cash'],
        [[['medicine_id' => 99999, 'quantity' => 1, 'unit_cost' => 500]], 'cash'],
        [[['medicine_id' => $m->id, 'quantity' => 1, 'unit_cost' => 500]], 'barter'],
        [[], 'cash'],
    ];

    foreach ($bad as [$items, $payment]) {
        expect(fn () => (new ReceivePurchase)->handle('PT X', today(), $payment, $items, pharmUser()))->toThrow(ValidationException::class);
    }
    expect($m->fresh()->stock)->toBe(10)->and(StockMovement::count())->toBe(0);
});

it('stock page flags low stock with the attention badge', function () {
    Medicine::factory()->create(['name' => 'Parasetamol 500 mg', 'stock' => 5, 'min_stock' => 20]);
    Medicine::factory()->create(['name' => 'Cetirizine 10 mg', 'stock' => 100, 'min_stock' => 20]);

    Livewire::actingAs(pharmUser())->test(Stock::class)
        ->assertSee('Parasetamol 500 mg')->assertSee('Stok menipis');
});

it('queue lists pending prescriptions with items and dispenses from the screen', function () {
    $m = Medicine::factory()->create(['name' => 'Ibuprofen 400 mg', 'stock' => 10]);
    $rx = pendingRx([[$m, 3]]);
    Prescription::create(['visit_id' => Visit::factory()->create(['status' => VisitStatus::Farmasi])->id]); // empty, hidden

    Livewire::actingAs(pharmUser())->test(Queue::class)
        ->assertSee('Ibuprofen 400 mg')
        ->call('dispense', $rx->id)
        ->assertHasNoErrors();

    expect($rx->fresh()->status)->toBe('dispensed')->and($m->fresh()->stock)->toBe(7);
});

it('queue shows the shortage message instead of failing', function () {
    $m = Medicine::factory()->create(['name' => 'Ibuprofen 400 mg', 'stock' => 1]);
    $rx = pendingRx([[$m, 3]]);

    Livewire::actingAs(pharmUser())->test(Queue::class)
        ->call('dispense', $rx->id)
        ->assertHasErrors('stock');

    expect($rx->fresh()->status)->toBe('pending');
});

it('purchases screen records a purchase', function () {
    $m = Medicine::factory()->create(['stock' => 0, 'cost_price' => 100]);

    Livewire::actingAs(pharmUser())->test(Purchases::class)
        ->set('supplier', 'PT Kimia Sehat')->set('purchased_at', today()->toDateString())->set('payment', 'cash')
        ->set('items', [['medicine_id' => (string) $m->id, 'quantity' => '12', 'unit_cost' => '900']])
        ->call('save')->assertHasNoErrors();

    expect($m->fresh()->stock)->toBe(12)->and($m->fresh()->cost_price)->toBe(900);
});

it('purchases screen shows field errors for bad input', function () {
    Livewire::actingAs(pharmUser())->test(Purchases::class)
        ->set('supplier', '')->set('items', [['medicine_id' => '', 'quantity' => '0', 'unit_cost' => '']])
        ->call('save')->assertHasErrors(['supplier', 'items.0.medicine_id', 'items.0.quantity', 'items.0.unit_cost']);
});

it('only farmasi and admin reach the pharmacy pages', function () {
    foreach (['pharmacy.queue', 'pharmacy.purchases', 'pharmacy.stock'] as $route) {
        $this->actingAs(pharmUser('farmasi'))->get(route($route))->assertOk();
        $this->actingAs(pharmUser('admin'))->get(route($route))->assertOk();
        $this->actingAs(pharmUser('kasir'))->get(route($route))->assertForbidden();
    }
});

it('blocks unauthorized users from every pharmacy component and action', function () {
    $m = Medicine::factory()->create(['stock' => 10]);
    $rx = pendingRx([[$m, 2]]);
    $outsider = pharmUser('kasir');

    foreach ([Queue::class, Purchases::class, Stock::class] as $component) {
        Livewire::actingAs($outsider)->test($component)->assertForbidden();
    }

    // A farmasi user mounts, then loses the role before the action call.
    $user = pharmUser();
    $test = Livewire::actingAs($user)->test(Queue::class);
    $user->syncRoles(['kasir']);
    $test->call('dispense', $rx->id)->assertForbidden();
    expect($rx->fresh()->status)->toBe('pending');

    $user2 = pharmUser();
    $test = Livewire::actingAs($user2)->test(Purchases::class);
    $user2->syncRoles(['kasir']);
    $test->set('supplier', 'PT X')->set('items', [['medicine_id' => (string) $m->id, 'quantity' => '1', 'unit_cost' => '100']])
        ->call('save')->assertForbidden();
    expect($m->fresh()->stock)->toBe(10);
});

it('shows Farmasi in the navigation for farmasi only among non-admin roles', function () {
    expect(array_column(\App\Support\Navigation::itemsFor(pharmUser('farmasi')), 'label'))->toContain('Farmasi');
    expect(array_column(\App\Support\Navigation::itemsFor(pharmUser('dokter')), 'label'))->not->toContain('Farmasi');
});

it('refuses to dispense when the visit is not in pharmacy and hides it from the queue', function () {
    foreach ([VisitStatus::Batal, VisitStatus::Diperiksa] as $status) {
        $m = Medicine::factory()->create(['name' => 'Obat '.$status->value, 'stock' => 10]);
        $rx = pendingRx([[$m, 2]]);
        $rx->visit->update(['status' => $status]);

        expect(fn () => (new DispensePrescription)->handle($rx, pharmUser()))->toThrow(ValidationException::class);

        expect($m->fresh()->stock)->toBe(10)->and(StockMovement::count())->toBe(0);
        expect($rx->fresh()->status)->toBe('pending')->and($rx->visit->fresh()->status)->toBe($status);

        Livewire::actingAs(pharmUser())->test(Queue::class)->assertDontSee('Obat '.$status->value);
    }
});

it('queue hides prescriptions without items', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    Prescription::create(['visit_id' => $visit->id]);

    Livewire::actingAs(pharmUser())->test(Queue::class)
        ->assertSee('Tidak ada resep menunggu')->assertDontSee($visit->patient->name);
});

it('refuses when the same medicine on two lines exceeds stock in aggregate', function () {
    $m = Medicine::factory()->create(['stock' => 5]);
    $rx = pendingRx([[$m, 3], [$m, 3]]);

    expect(fn () => (new DispensePrescription)->handle($rx, pharmUser()))->toThrow(ValidationException::class);
    expect($m->fresh()->stock)->toBe(5)->and(StockMovement::count())->toBe(0)->and($rx->fresh()->status)->toBe('pending');
});

it('purchases screen refuses a purchase dated in a closed month', function () {
    $m = Medicine::factory()->create(['stock' => 0]);
    app(\App\Accounting\JournalPoster::class)->post(now()->subMonthNoOverflow()->startOfMonth()->addDays(2), 'Modal', [
        ['account' => \App\Accounting\AccountCodes::BANK, 'debit' => 100], ['account' => \App\Accounting\AccountCodes::MODAL, 'credit' => 100],
    ]);
    $last = now()->subMonthNoOverflow();
    app(\App\Accounting\PeriodCloser::class)->close($last->year, $last->month, pharmUser('admin'));

    Livewire::actingAs(pharmUser())->test(Purchases::class)
        ->set('supplier', 'PT Kimia Sehat')->set('purchased_at', $last->copy()->startOfMonth()->addDays(5)->toDateString())
        ->set('items', [['medicine_id' => (string) $m->id, 'quantity' => '5', 'unit_cost' => '900']])
        ->call('save')->assertHasErrors(['purchased_at'])->assertSee('sudah ditutup');

    expect($m->fresh()->stock)->toBe(0);
});

it('purchases screen refuses a purchase dated in the future', function () {
    $m = Medicine::factory()->create(['stock' => 0]);

    Livewire::actingAs(pharmUser())->test(Purchases::class)
        ->set('supplier', 'PT Kimia Sehat')->set('purchased_at', today()->addDay()->toDateString())
        ->set('items', [['medicine_id' => (string) $m->id, 'quantity' => '5', 'unit_cost' => '900']])
        ->call('save')->assertHasErrors(['purchased_at']);

    expect($m->fresh()->stock)->toBe(0);
});
