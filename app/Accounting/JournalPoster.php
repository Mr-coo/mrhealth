<?php

namespace App\Accounting;

use App\Accounting\Exceptions\ClosedPeriodException;
use App\Accounting\Exceptions\UnbalancedJournalException;
use App\Models\Account;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalPoster
{
    public function __construct(private PeriodCloser $periods) {}

    /**
     * @param  array<int, array{account: string, debit?: int, credit?: int, memo?: ?string}>  $lines
     */
    public function post(Carbon $date, string $description, array $lines, ?Model $source = null, ?string $sourceKey = null): JournalEntry
    {
        // Safe inside an outer transaction (savepoint); the retry covers a number or source_key race.
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => $this->write($date, $description, $lines, $source, $sourceKey), attempts: 3);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    public function reverse(JournalEntry $entry, Carbon $date, string $reason): JournalEntry
    {
        return DB::transaction(function () use ($entry, $date, $reason) {
            $entry = JournalEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($entry->reverses_id !== null) {
                throw ValidationException::withMessages(['entry' => 'Jurnal pembalik tidak dapat dibalik lagi.']);
            }
            if (JournalEntry::where('reverses_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['entry' => 'Jurnal ini sudah dibalik.']);
            }

            $lines = $entry->lines()->with('account')->get()->map(fn ($l) => [
                'account' => $l->account->code,
                'debit' => (int) $l->credit,
                'credit' => (int) $l->debit,
                'memo' => $l->memo,
            ])->all();

            $reversal = $this->post($date, "Pembalikan {$entry->number}: {$reason}", $lines, null, 'reversal:'.$entry->id);
            $reversal->forceFill(['reverses_id' => $entry->id])->save();

            return $reversal;
        }, attempts: 3);
    }

    /** The wanted date if its month is open, otherwise today. */
    public function postingDate(Carbon $wanted): Carbon
    {
        return $this->periods->isClosed($wanted) ? now()->startOfDay() : $wanted->copy();
    }

    private function write(Carbon $date, string $description, array $lines, ?Model $source, ?string $sourceKey): JournalEntry
    {
        if ($sourceKey !== null && ($existing = JournalEntry::where('source_key', $sourceKey)->first())) {
            return $existing->load('lines.account');
        }

        $accounts = $this->validate($date, $lines);

        $month = $date->format('Ym');
        $last = JournalEntry::where('number', 'like', "JU-{$month}-%")->orderByDesc('number')->lockForUpdate()->value('number');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        $entry = JournalEntry::create([
            'number' => sprintf('JU-%s-%04d', $month, $next),
            'date' => $date->toDateString(),
            'description' => $description,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'source_key' => $sourceKey,
            'posted_by' => auth()->id(),
        ]);

        foreach ($lines as $line) {
            $entry->lines()->create([
                'account_id' => $accounts[$line['account']]->id,
                'debit' => (int) ($line['debit'] ?? 0),
                'credit' => (int) ($line['credit'] ?? 0),
                'memo' => $line['memo'] ?? null,
            ]);
        }

        return $entry->load('lines.account');
    }

    /** @return array<string, Account> accounts keyed by code */
    private function validate(Carbon $date, array $lines): array
    {
        if ($this->periods->isClosed($date)) {
            throw ClosedPeriodException::forMonth($date->year, $date->month);
        }
        if (count($lines) < 2) {
            throw new UnbalancedJournalException('Jurnal harus memiliki minimal dua baris.');
        }

        $debit = $credit = 0;
        foreach ($lines as $line) {
            $d = (int) ($line['debit'] ?? 0);
            $c = (int) ($line['credit'] ?? 0);
            if ($d < 0 || $c < 0 || ($d > 0) === ($c > 0)) {
                throw new UnbalancedJournalException('Setiap baris jurnal harus berisi tepat satu sisi, debit atau kredit, dengan nilai positif.');
            }
            $debit += $d;
            $credit += $c;
        }
        if ($debit !== $credit) {
            throw new UnbalancedJournalException("Jurnal tidak seimbang: debit {$debit}, kredit {$credit}.");
        }

        $codes = array_unique(array_column($lines, 'account'));
        $accounts = Account::whereIn('code', $codes)->where('is_active', true)->get()->keyBy('code');
        if ($missing = array_diff($codes, $accounts->keys()->all())) {
            throw new UnbalancedJournalException('Akun tidak ditemukan atau tidak aktif: '.implode(', ', $missing).'.');
        }

        return $accounts->all();
    }
}
