<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** A user with one role (billing, journal and cancellation tests). */
function billingUser(string $role = 'kasir'): App\Models\User
{
    $user = App\Models\User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * A visit that has left the exam room and the pharmacy, ready for the cashier.
 * Medicines are dispensed through the real action, so their HPP journal exists.
 *
 * @param  array<int, int>  $services  service prices
 * @param  array<int, array{0: int, 1: int, 2: int}>  $medicines  [quantity, unit_price, unit_cost]
 */
function readyVisit(App\Enums\Payer $payer = App\Enums\Payer::Umum, array $services = [75000], array $medicines = [[2, 12000, 7000]]): App\Models\Visit
{
    $visit = App\Models\Visit::factory()->create([
        'payer' => $payer,
        'status' => $medicines ? App\Enums\VisitStatus::Farmasi : App\Enums\VisitStatus::SelesaiPeriksa,
    ]);

    foreach ($services as $price) {
        $service = App\Models\MedicalService::factory()->create(['price' => $price]);
        $visit->procedures()->create(['medical_service_id' => $service->id, 'price' => $price]);
    }

    if ($medicines) {
        $rx = App\Models\Prescription::create(['visit_id' => $visit->id]);
        foreach ($medicines as [$quantity, $price, $cost]) {
            $medicine = App\Models\Medicine::factory()->create(['sell_price' => $price, 'cost_price' => $cost, 'stock' => 100]);
            $rx->items()->create([
                'medicine_id' => $medicine->id, 'quantity' => $quantity, 'dose' => '3 x 1',
                'unit_price' => $price, 'unit_cost' => $cost,
            ]);
        }
        (new App\Actions\Pharmacy\DispensePrescription)->handle($rx, billingUser('farmasi'));
    }

    return $visit->fresh();
}

/**
 * Lines of the journal with this source key as [account code, debit, credit], sorted.
 *
 * @return array<int, array{0: string, 1: int, 2: int}>
 */
function journalLinesFor(string $sourceKey): array
{
    return App\Models\JournalEntry::where('source_key', $sourceKey)->sole()
        ->lines()->with('account')->get()
        ->map(fn ($l) => [$l->account->code, (int) $l->debit, (int) $l->credit])
        ->sortBy(fn ($l) => $l[0].'-'.$l[1])
        ->values()->all();
}
