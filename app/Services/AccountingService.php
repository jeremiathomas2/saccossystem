<?php

namespace App\Services;

use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Double-entry general ledger engine.
 *
 * Every financial movement in the system posts through here so that the
 * accounting equation is always preserved and posted records stay immutable.
 */
class AccountingService
{
    /** Resolve a chart-of-accounts id by code (memoised for the request). */
    public static function accountId(string $code): ?int
    {
        static $cache = [];

        return $cache[$code] ??= Account::query()->where('code', $code)->value('id');
    }

    /**
     * Post a balanced journal entry.
     *
     * @param  array{entry_date?:?string,narration:string,reference?:?string,branch_id?:?int,source_type?:?string,source_id?:?int}  $data
     * @param  list<array{account_id:int|string|null,debit?:float|int,credit?:float|int,narration?:?string}>  $lines
     */
    public static function postEntry(array $data, array $lines, ?User $user = null, string $status = 'posted', string $prefix = 'JN'): JournalEntry
    {
        $lines = array_values(array_filter(
            $lines,
            fn ($l) => (float) ($l['debit'] ?? 0) != 0.0 || (float) ($l['credit'] ?? 0) != 0.0,
        ));

        if ($lines === []) {
            throw new RuntimeException('A journal entry requires at least one debit and one credit line.');
        }

        $debit = round(array_sum(array_map(fn ($l) => (float) ($l['debit'] ?? 0), $lines)), 2);
        $credit = round(array_sum(array_map(fn ($l) => (float) ($l['credit'] ?? 0), $lines)), 2);

        if ($debit !== $credit) {
            throw new RuntimeException("Journal is not balanced: debit {$debit} vs credit {$credit}.");
        }

        if ($debit <= 0.0) {
            throw new RuntimeException('Journal amount must be greater than zero.');
        }

        return DB::transaction(function () use ($data, $lines, $user, $status, $debit, $credit, $prefix) {
            $entry = JournalEntry::create([
                'organization_id' => Organization::current()?->id,
                'branch_id' => $data['branch_id'] ?? null,
                'fiscal_period_id' => FiscalPeriod::open()?->id,
                'journal_no' => reference(JournalEntry::class, 'journal_no', $prefix, 6),
                'entry_date' => $data['entry_date'] ?? now()->toDateString(),
                'reference' => $data['reference'] ?? null,
                'narration' => $data['narration'],
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'total_debit' => $debit,
                'total_credit' => $credit,
                'status' => $status,
                'posted_at' => $status === 'posted' ? now() : null,
                'posted_by' => $status === 'posted' ? $user?->id : null,
                'created_by' => $user?->id,
            ]);

            foreach ($lines as $line) {
                if (! ($line['account_id'] ?? null)) {
                    continue;
                }

                $entry->lines()->create([
                    'account_id' => $line['account_id'],
                    'debit' => (float) ($line['debit'] ?? 0),
                    'credit' => (float) ($line['credit'] ?? 0),
                    'narration' => $line['narration'] ?? $data['narration'],
                ]);

                if ($status === 'posted') {
                    static::applyToAccount((int) $line['account_id'], (float) ($line['debit'] ?? 0), (float) ($line['credit'] ?? 0));
                }
            }

            return $entry->load('lines');
        });
    }

    /**
     * Two-line manual journal built from an accounting form payload.
     */
    public static function postManual(?User $user, array $data): JournalEntry
    {
        $amount = round((float) $data['amount'], 2);

        return static::postEntry([
            'entry_date' => $data['entry_date'] ?? now()->toDateString(),
            'narration' => $data['narration'],
            'reference' => $data['reference'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
        ], [
            ['account_id' => $data['debit_account_id'], 'debit' => $amount, 'credit' => 0],
            ['account_id' => $data['credit_account_id'], 'debit' => 0, 'credit' => $amount],
        ], $user);
    }

    /**
     * Reverse a posted journal by posting the mirror entry (posted records are never edited).
     */
    public static function reverse(JournalEntry $entry, ?User $user = null, ?string $reason = null): JournalEntry
    {
        if ($entry->status !== 'posted') {
            throw new RuntimeException('Only posted journal entries can be reversed.');
        }

        $entry->loadMissing('lines');

        $reversal = static::postEntry([
            'entry_date' => now()->toDateString(),
            'narration' => 'Reversal of '.$entry->journal_no.($reason ? ' · '.$reason : ''),
            'reference' => $entry->journal_no,
            'branch_id' => $entry->branch_id,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
        ], $entry->lines->map(fn ($line) => [
            'account_id' => $line->account_id,
            'debit' => (float) $line->credit,
            'credit' => (float) $line->debit,
        ])->all(), $user, 'posted', 'RV');

        $entry->update(['status' => 'reversed', 'reversed_by_entry_id' => $reversal->id]);
        $reversal->update(['reversal_of_entry_id' => $entry->id]);

        return $reversal;
    }

    protected static function applyToAccount(int $accountId, float $debit, float $credit): void
    {
        $account = Account::find($accountId);

        if (! $account) {
            return;
        }

        $delta = $account->normal_balance === 'credit' ? ($credit - $debit) : ($debit - $credit);
        $account->increment('balance', $delta);

        $parentId = $account->parent_id;
        while ($parentId && ($parent = Account::find($parentId))) {
            $parent->increment('balance', $delta);
            $parentId = $parent->parent_id;
        }
    }
}
