<?php

use App\Models\Icd10;
use App\Models\Medicine;
use App\Models\Patient;
use Database\Seeders\Icd10Seeder;
use Illuminate\Database\QueryException;

it('generates sequential medical record numbers', function () {
    expect(Patient::nextNoRm())->toBe('RM-000001');

    Patient::factory()->create(['no_rm' => 'RM-000041']);

    expect(Patient::nextNoRm())->toBe('RM-000042');
});

it('rejects duplicate nik', function () {
    Patient::factory()->create(['nik' => '9901010101010101']);

    Patient::factory()->create(['nik' => '9901010101010101']);
})->throws(QueryException::class);

it('icd10 search matches code prefix and name', function () {
    $this->seed(Icd10Seeder::class);

    expect(Icd10::search('J06')->pluck('code'))->toContain('J06.9')
        ->and(Icd10::search('respiratory')->pluck('name'))
        ->toContain('Acute upper respiratory infection, unspecified');
});

it('medicine is low when stock at or below minimum', function () {
    expect(Medicine::factory()->make(['stock' => 20, 'min_stock' => 20])->isLow())->toBeTrue()
        ->and(Medicine::factory()->make(['stock' => 5, 'min_stock' => 20])->isLow())->toBeTrue()
        ->and(Medicine::factory()->make(['stock' => 21, 'min_stock' => 20])->isLow())->toBeFalse();
});

it('generates patient fixtures that avoid mock failure paths', function () {
    $patients = Patient::factory()->withBpjs()->count(30)->create();

    foreach ($patients as $p) {
        expect($p->nik)->toMatch('/^99\d{14}$/')
            ->and(str_ends_with($p->nik, '0000'))->toBeFalse()
            ->and($p->no_bpjs)->toMatch('/^000\d{9}[0-8]$/');
    }
});

it('icd10 search finds both HIV categories with WHO titles', function () {
    $this->seed(Icd10Seeder::class);

    expect(Icd10::search('B2')->pluck('name', 'code')->all())->toMatchArray([
        'B20' => 'Human immunodeficiency virus [HIV] disease resulting in infectious and parasitic diseases',
        'B24' => 'Unspecified human immunodeficiency virus [HIV] disease',
    ]);
});
