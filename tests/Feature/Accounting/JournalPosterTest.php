<?php

use App\Accounting\AccountCodes;
use App\Accounting\Exceptions\AccountingException;
use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\UnbalancedJournalException;
use App\Accounting\JournalPoster;
use App\Accounting\PeriodCloser;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(ChartOfAccountsSeeder::class);
    $this->poster = new JournalPoster(new PeriodCloser);
    $this->lines = [
        ['account' => AccountCodes::KAS, 'debit' => 150000, 'credit' => 0],
        ['account' => AccountCodes::PENDAPATAN_JASA, 'debit' => 0, 'credit' => 150000],
    ];
});

it('posts a balanced entry', function () {
    $e = $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines);

    expect($e->lines)->toHaveCount(2)
        ->and((int) $e->lines->sum('debit'))->toBe(150000)
        ->and((int) $e->lines->sum('credit'))->toBe(150000);
});

it('refuses an unbalanced entry and writes nothing', function () {
    $this->lines[1]['credit'] = 100000;

    expect(fn () => $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines))
        ->toThrow(UnbalancedJournalException::class);
    expect(JournalEntry::count())->toBe(0)->and(JournalLine::count())->toBe(0);
});

it('refuses a single line', function () {
    expect(fn () => $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', [$this->lines[0]]))
        ->toThrow(UnbalancedJournalException::class);
});

it('refuses a line with both debit and credit', function () {
    $this->lines[0]['credit'] = 5;
    expect(fn () => $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines))
        ->toThrow(UnbalancedJournalException::class);
});

it('refuses an unknown account', function () {
    $this->lines[0]['account'] = '9999';
    expect(fn () => $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines))
        ->toThrow(UnbalancedJournalException::class);
    expect(JournalEntry::count())->toBe(0);
});

it('refuses posting into a closed month', function () {
    $this->poster->post(Carbon::parse('2026-11-10'), 'Tes', $this->lines);
    (new PeriodCloser)->close(2026, 11, User::factory()->create());

    expect(fn () => $this->poster->post(Carbon::parse('2026-11-20'), 'Tes', $this->lines))
        ->toThrow(ClosedPeriodException::class);
    expect(is_subclass_of(ClosedPeriodException::class, AccountingException::class))->toBeTrue();
});

it('posts only once per source key', function () {
    $a = $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines, null, 'k1');
    $b = $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', [], null, 'k1');

    expect($b->id)->toBe($a->id)->and(JournalEntry::count())->toBe(1);
});

it('reversal swaps sides and links the original', function () {
    $a = $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines);
    $r = $this->poster->reverse($a, Carbon::parse('2026-12-11'), 'Salah');

    expect($r->reverses_id)->toBe($a->id)
        ->and($r->source_key)->toBe('reversal:'.$a->id)
        ->and($r->lines->firstWhere('debit', '>', 0)->account->code)->toBe(AccountCodes::PENDAPATAN_JASA);
});

it('refuses reversing twice or reversing a reversal', function () {
    $a = $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines);
    $r = $this->poster->reverse($a, Carbon::parse('2026-12-11'), 'Salah');

    expect(fn () => $this->poster->reverse($a, Carbon::parse('2026-12-11'), 'Lagi'))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->poster->reverse($r, Carbon::parse('2026-12-11'), 'Balik'))
        ->toThrow(ValidationException::class);
});

it('refuses a reversal dated in a closed month', function () {
    $a = $this->poster->post(Carbon::parse('2026-11-10'), 'Tes', $this->lines);
    (new PeriodCloser)->close(2026, 11, User::factory()->create());

    expect(fn () => $this->poster->reverse($a, Carbon::parse('2026-11-20'), 'Salah'))
        ->toThrow(ClosedPeriodException::class);
});

it('postingDate falls forward to today when the month is closed', function () {
    Carbon::setTestNow('2026-12-14');
    $this->poster->post(Carbon::parse('2026-11-10'), 'Tes', $this->lines);
    (new PeriodCloser)->close(2026, 11, User::factory()->create());

    expect($this->poster->postingDate(Carbon::parse('2026-11-20'))->toDateString())->toBe('2026-12-14')
        ->and($this->poster->postingDate(Carbon::parse('2026-12-01'))->toDateString())->toBe('2026-12-01');
});

it('closes months in order and not the current month', function () {
    Carbon::setTestNow('2026-12-14');
    $by = User::factory()->create();
    $this->poster->post(Carbon::parse('2026-10-10'), 'Tes', $this->lines);
    $this->poster->post(Carbon::parse('2026-11-10'), 'Tes', $this->lines);
    $closer = new PeriodCloser;

    expect(fn () => $closer->close(2026, 11, $by))->toThrow(ValidationException::class);
    expect(fn () => $closer->close(2026, 12, $by))->toThrow(ValidationException::class);
    $closer->close(2026, 10, $by);
    $closer->close(2026, 11, $by);
    expect($closer->isClosed(Carbon::parse('2026-11-30')))->toBeTrue()
        ->and($closer->isClosed(Carbon::parse('2026-12-01')))->toBeFalse();
});

it('numbers entries sequentially per month', function () {
    $d = Carbon::parse('2026-12-10');
    $a = $this->poster->post($d, 'A', $this->lines);
    $b = $this->poster->post($d, 'B', $this->lines);
    $c = $this->poster->post(Carbon::parse('2026-11-01'), 'C', $this->lines);

    expect([$a->number, $b->number, $c->number])->toBe(['JU-202612-0001', 'JU-202612-0002', 'JU-202611-0001']);
});

it('works inside an outer transaction and rolls back with it', function () {
    try {
        DB::transaction(function () {
            $this->poster->post(Carbon::parse('2026-12-10'), 'Tes', $this->lines);
            throw new RuntimeException('x');
        });
    } catch (RuntimeException) {
    }
    expect(JournalEntry::count())->toBe(0);
});

it('closing a month freezes every earlier date too', function () {
    Carbon::setTestNow('2026-12-14');
    $closer = new PeriodCloser;
    $this->poster->post(Carbon::parse('2026-11-10'), 'Tes', $this->lines);
    $closer->close(2026, 11, User::factory()->create());

    expect($closer->isClosed(Carbon::parse('2020-01-01')))->toBeTrue()
        ->and($closer->isClosed(Carbon::parse('2026-10-31')))->toBeTrue()
        ->and($closer->isClosed(Carbon::parse('2026-12-01')))->toBeFalse();
    expect(fn () => $this->poster->post(Carbon::parse('2026-10-15'), 'Tes', $this->lines))
        ->toThrow(ClosedPeriodException::class);
});

it('postingDate moves a date before the latest closed month to the first open day', function () {
    Carbon::setTestNow('2026-12-14');
    $this->poster->post(Carbon::parse('2026-11-10'), 'Tes', $this->lines);
    (new PeriodCloser)->close(2026, 11, User::factory()->create());

    expect($this->poster->postingDate(Carbon::parse('2026-09-05'))->toDateString())->toBe('2026-12-14');
});
