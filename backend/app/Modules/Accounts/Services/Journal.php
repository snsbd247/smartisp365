<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\JournalEntry;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Support\AccountSettings;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * জার্নালের একমাত্র দরজা (architecture.md §৭ ট)। প্রতিটা এন্ট্রির debit = credit, আর একটা কাজের (source) একটাই এন্ট্রি।
 * লাইন: [খাত (id বা system_key), টাকা, পক্ষ]; টাকা + হলে debit, − হলে credit; পক্ষ = ['user', 5] এর মতো।
 */
class Journal
{
    /** @var array<string, int> */
    private array $ids = [];

    /** system_key → account id */
    public function id(string $key): int
    {
        return $this->ids[$key] ??= Account::where('system_key', $key)->value('id') ?? throw new LogicException("হিসাবের খাত নেই: {$key}");
    }

    public function has(string $source): bool
    {
        return JournalEntry::where('source', $source)->exists();
    }

    /** @param  list<array{0: int|string, 1: float, 2?: ?array{0: string, 1: ?int}}>  $lines */
    public function post(string $source, string $type, CarbonInterface|string $date, ?string $narration, array $lines, ?int $branchId = null, ?int $userId = null): ?JournalEntry
    {
        $rows = [];
        foreach ($lines as $line) {
            $account = is_numeric($line[0]) ? (int) $line[0] : $this->id($line[0]);
            [$party, $partyId] = isset($line[2][1]) ? $line[2] : [null, null];
            $key = "{$account}|{$party}|{$partyId}";
            $rows[$key] ??= ['account_id' => $account, 'party_type' => $party, 'party_id' => $partyId, 'amount' => 0.0];
            $rows[$key]['amount'] += (float) $line[1];
        }
        $rows = array_filter($rows, fn ($r) => abs(round($r['amount'], 2)) >= 0.01);
        if (! $rows) {
            return null;
        }
        $off = round(array_sum(array_map(fn ($r) => round($r['amount'], 2), $rows)), 2);
        if ($off !== 0.0) {
            throw new LogicException("জার্নাল মেলেনি ({$source}): পার্থক্য {$off}");
        }
        if ($entry = JournalEntry::where('source', $source)->first()) {
            return $entry;
        }
        $date = $this->openDate(Carbon::parse($date));

        try {
            return DB::transaction(function () use ($source, $type, $date, $narration, $rows, $branchId, $userId) {
                $entry = JournalEntry::create(['source' => $source, 'type' => $type, 'date' => $date->toDateString(),
                    'narration' => $narration === null ? null : mb_substr($narration, 0, 255), 'branch_id' => $branchId, 'created_by' => $userId]);
                $entry->forceFill(['entry_no' => sprintf('JV-%s-%06d', $date->format('ym'), $entry->id)])->saveQuietly();
                JournalLine::insert(array_values(array_map(function ($r) use ($entry, $date, $branchId) {
                    $amount = round($r['amount'], 2);

                    return ['journal_entry_id' => $entry->id, 'account_id' => $r['account_id'], 'date' => $date->toDateString(), 'branch_id' => $branchId,
                        'debit' => max(0, $amount), 'credit' => max(0, -$amount), 'party_type' => $r['party_type'], 'party_id' => $r['party_id']];
                }, $rows)));

                return $entry;
            });
        } catch (UniqueConstraintViolationException) { // একই সময়ে আরেক জায়গা থেকে লেখা হয়ে গেছে
            return JournalEntry::where('source', $source)->first();
        }
    }

    /** আগের এন্ট্রির উল্টো (বাতিল হলে); আগেরটা না থাকলে কিছু হয় না */
    public function reverse(string $source, string $original, CarbonInterface|string $date, string $narration, ?int $userId = null): ?JournalEntry
    {
        $entry = JournalEntry::with('lines')->where('source', $original)->first();

        return $entry ? $this->post($source, 'reversal', $date, $narration,
            $entry->lines->map(fn (JournalLine $l) => [$l->account_id, $l->credit - $l->debit, [$l->party_type, $l->party_id]])->all(), $entry->branch_id, $userId) : null;
    }

    /** শুরুর ব্যালেন্সের মতো বসানো তথ্য বদলালে আগেরটা মুছে নতুন */
    public function replace(string $source, string $type, CarbonInterface|string $date, string $narration, array $lines, ?int $branchId = null, ?int $userId = null): ?JournalEntry
    {
        return DB::transaction(function () use ($source, $type, $date, $narration, $lines, $branchId, $userId) {
            JournalEntry::where('source', $source)->first()?->delete();

            return $this->post($source, $type, $date, $narration, $lines, $branchId, $userId);
        });
    }

    /** হিসাব বন্ধ করা সময়ের ভেতরে পড়লে বন্ধের পরের দিনে */
    public function openDate(CarbonInterface $date): CarbonInterface
    {
        $locked = AccountSettings::get('locked_until');

        return $locked && $date->toDateString() <= $locked ? Carbon::parse($locked)->addDay() : $date;
    }

    /** একটা খাতের ব্যালেন্স (debit − credit), চাইলে নির্দিষ্ট তারিখ পর্যন্ত */
    public function balance(int $accountId, CarbonInterface|string|null $upto = null): float
    {
        return round((float) JournalLine::where('account_id', $accountId)
            ->when($upto, fn ($q) => $q->where('date', '<=', Carbon::parse($upto)->toDateString()))
            ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b'), 2);
    }
}
