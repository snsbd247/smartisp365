<?php

namespace App\Modules\Demo\Services;

use App\Modules\Accounts\Services\AutoPoster;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Core\Models\Setting;
use App\Modules\Demo\Support\Demo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * demo:seed এর আগে ও পরে প্রতিটা টেবিলের শেষ id লেখা থাকে; মাঝের সব সারি ডেমো।
 * পরে ডেমো কাস্টমারের নামে যা হয়েছে (নতুন বিল, পেমেন্ট, টিকেট …) তাও যায়।
 * মালিক পরে নিজে যা যোগ করেছেন তা থাকে; সেটা কোনো ডেমো প্যাকেজ, এলাকা বা প্রোডাক্ট ব্যবহার করলে ওই প্যাকেজ/এলাকা/প্রোডাক্টও থাকে।
 */
final class DemoCleaner
{
    /** সিস্টেমের নিজের টেবিল; ডেমো চলার সময় এখানে আসল কিছু লেখা হতে পারে */
    public const SYSTEM = ['migrations', 'jobs', 'failed_jobs', 'job_batches', 'server_metrics', 'backups', 'backup_restore_tests', 'settings', 'roles', 'permissions',
        'sms_templates', 'personal_access_tokens', 'otp_codes'];

    /** এগুলো পরে যোগ করা আসল তথ্যে ব্যবহার হলে রেখে দেওয়া হয় */
    private const KEEP = ['branches', 'zones', 'areas', 'packages', 'products', 'product_categories', 'vendors', 'warehouses', 'routers', 'network_devices',
        'departments', 'designations', 'ticket_categories', 'purchase_orders', 'money_accounts', 'accounts'];

    /** null হতে পারে এমন কলাম, তবু মালিক (কাস্টমার, রাউটার) গেলে সারিটাও যাবে */
    private const OWNED = ['notification_logs.customer_id', 'tickets.customer_id', 'work_orders.customer_id', 'connection_requests.customer_id', 'product_sales.customer_id',
        'vouchers.customer_id', 'payment_gateway_transactions.customer_id', 'mfs_inbox_messages.customer_id', 'approval_requests.customer_id', 'login_activities.customer_id',
        'login_activities.user_id', 'log_sources.router_id', 'log_sources.network_device_id', 'ip_pools.router_id', 'nat_plans.router_id'];

    private const FILES = ['customer_documents' => 'path', 'work_order_photos' => 'path', 'ticket_attachments' => 'path', 'vouchers' => 'attachment'];

    /** @var array<string, array{0: int, 1: int}> টেবিল => (শুরু, শেষ] */
    private array $range = [];

    /** @var array<string, array<int, true>> পরে যোগ হওয়া, তবু মুছতে হবে */
    private array $extra = [];

    /** @var array<string, array<int, true>> ডেমো, তবু রাখতে হবে */
    private array $kept = [];

    /** @var list<array{table: string, column: string, parent: string, null: bool}> */
    private array $links = [];

    /** @return array<string, int> প্রতিটা টেবিলের শেষ id */
    public static function marks(): array
    {
        $marks = [];
        foreach (self::tables() as $table) {
            $marks[$table] = (int) DB::table($table)->max('id');
        }

        return $marks;
    }

    /** @return list<string> সংখ্যার id আছে এমন টেবিল */
    private static function tables(): array
    {
        $schema = DB::getDriverName() === 'mysql' ? DB::getDatabaseName() : null;

        return array_values(array_filter(Schema::getTableListing($schema, false), fn ($t) => ! in_array($t, self::SYSTEM, true) && $t !== 'notifications'
            && ! str_starts_with($t, 'sqlite_') && ! str_starts_with($t, 'rad') && Schema::hasColumn($t, 'id') && in_array(Schema::getColumnType($t, 'id'), ['bigint', 'int', 'integer'], true)));
    }

    /**
     * @return array{deleted: int, later: array<string, int>, kept: array<string, int>} later = ডেমোর পরে হওয়া, তবু মুছবে
     */
    public function plan(array $manifest): array
    {
        $this->range = $this->extra = $this->kept = $this->links = [];
        foreach ($manifest['before'] as $table => $from) {
            $to = $manifest['after'][$table] ?? (int) DB::table($table)->max('id'); // মাঝপথে থামা ইমপোর্টে after নেই
            if ($to > $from) {
                $this->range[$table] = [$from, $to];
            }
        }
        // এর পরের আর্কাইভ আগেরগুলোর সাথে শিকলে বাঁধা; আসল আর্কাইভ থাকলে ডেমোরটাও থাকে
        if (isset($this->range['log_archives']) && DB::table('log_archives')->where('id', '>', $this->range['log_archives'][1])->exists()) {
            unset($this->range['log_archives']);
        }
        $this->readLinks(array_keys($manifest['before']));

        // ১. ডেমো কাস্টমার, কর্মচারী ইত্যাদির নামে পরে যা হয়েছে
        $this->take('noc_samples', DB::table('noc_samples')->where('id', '>', $this->range['noc_samples'][1] ?? PHP_INT_MAX)->pluck('id')->all());
        $owned = array_filter($this->links, fn ($l) => in_array("{$l['table']}.{$l['column']}", self::OWNED, true) || (! $l['null'] && ! in_array($l['parent'], self::KEEP, true)));
        do {
            $added = 0;
            foreach ($owned as $l) {
                $added += $this->take($l['table'], $this->alive($l['table'])->where(fn ($q) => $this->gone($q, $l['column'], $l['parent']))->pluck('id')->all());
            }
        } while ($added);

        // ২. আসল তথ্যে যেসব ডেমো প্যাকেজ, এলাকা … লাগছে
        $catalog = array_filter($this->links, fn ($l) => in_array($l['parent'], self::KEEP, true));
        do {
            $added = 0;
            foreach ($catalog as $l) {
                if (! isset($this->range[$l['parent']])) {
                    continue;
                }
                foreach ($this->alive($l['table'])->where(fn ($q) => $this->gone($q, $l['column'], $l['parent']))->distinct()->pluck($l['column']) as $id) {
                    $this->kept[$l['parent']][$id] = true;
                    $added++;
                }
            }
        } while ($added);

        $count = 0;
        foreach (array_keys($this->range + $this->extra) as $table) {
            $count += DB::table($table)->where(fn ($q) => $this->gone($q, 'id', $table))->count();
        }

        return ['deleted' => $count, 'later' => array_filter(array_map('count', array_diff_key($this->extra, ['noc_samples' => 1]))), 'kept' => array_filter(array_map('count', $this->kept))];
    }

    /** plan() এর পরে */
    public function run(array $manifest): void
    {
        $files = $this->files($manifest);
        $sources = $this->journalSources();
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($manifest, $sources) {
                if (DB::getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }
                $this->journals($sources);
                foreach ($this->links as $l) {
                    if ($l['null'] && (isset($this->range[$l['parent']]) || isset($this->extra[$l['parent']]))) {
                        $this->alive($l['table'])->where(fn ($q) => $this->gone($q, $l['column'], $l['parent']))->update([$l['column'] => null]);
                    }
                }
                $this->loose($manifest);
                foreach (array_keys($this->range + $this->extra) as $table) {
                    DB::table($table)->where(fn ($q) => $this->gone($q, 'id', $table))->delete();
                }
                $this->settings($manifest);
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        Cache::flush();
        $root = BtrcSettings::archivePath();
        foreach ($files['btrc'] as $file) {
            @chmod("{$root}/{$file}", 0640);
            @unlink("{$root}/{$file}");
        }
        Storage::disk('local')->delete($files['local']);
        $this->resetCounters();
    }

    // ── কোন সারি যাবে ──────────────────────────────────

    /** @param list<string> $tables */
    private function readLinks(array $tables): void
    {
        foreach ($tables as $table) {
            $nullable = null;
            foreach (Schema::getForeignKeys($table) as $key) {
                $column = $key['columns'][0];
                if ($key['on_delete'] === 'set null') {
                    $null = true;
                } elseif ($key['on_delete'] === 'cascade') {
                    $null = false;
                } else {
                    $nullable ??= array_column(Schema::getColumns($table), 'nullable', 'name');
                    $null = (bool) $nullable[$column];
                }
                $this->links[] = ['table' => $table, 'column' => $column, 'parent' => $key['foreign_table'], 'null' => $null];
            }
        }
        foreach (self::OWNED as $name) { // foreign key ছাড়া কলামগুলোও
            [$table, $column] = explode('.', $name);
            if (! array_filter($this->links, fn ($l) => $l['table'] === $table && $l['column'] === $column) && Schema::hasColumn($table, $column)) {
                $this->links[] = ['table' => $table, 'column' => $column, 'parent' => ['customer_id' => 'customers', 'user_id' => 'users', 'router_id' => 'routers', 'network_device_id' => 'network_devices'][$column], 'null' => true];
            }
        }
    }

    /** $column এর মান $parent এর মুছে যাওয়া সারি */
    private function gone(Builder $query, string $column, string $parent): void
    {
        [$from, $to] = $this->range[$parent] ?? [0, 0];
        $query->where(function ($q) use ($column, $parent, $from, $to) {
            $q->where(fn ($w) => $w->where($column, '>', $from)->where($column, '<=', $to));
            foreach (array_chunk(array_keys($this->extra[$parent] ?? []), 1000) as $ids) {
                $q->orWhereIn($column, $ids);
            }
        });
        if ($kept = array_keys($this->kept[$parent] ?? [])) {
            $query->whereNotIn($column, $kept);
        }
    }

    /** যেসব সারি থাকবে */
    private function alive(string $table): Builder
    {
        [$from, $to] = $this->range[$table] ?? [0, 0];
        $kept = array_keys($this->kept[$table] ?? []);
        $query = DB::table($table)->where(fn ($q) => $q->where('id', '<=', $from)->orWhere('id', '>', $to)->when($kept, fn ($w) => $w->orWhereIn('id', $kept)));
        foreach (array_chunk(array_keys($this->extra[$table] ?? []), 1000) as $ids) {
            $query->whereNotIn('id', $ids);
        }

        return $query;
    }

    private function take(string $table, array $ids): int
    {
        $this->extra[$table] ??= [];
        foreach ($ids as $id) {
            $this->extra[$table][$id] = true;
        }

        return count($ids);
    }

    // ── foreign key ছাড়া সম্পর্ক ──────────────────────────

    /** যে সারি থেকে জার্নাল হয় সেগুলো গেলে তার জার্নালও যাবে @return list<string> */
    private function journalSources(): array
    {
        $prefixes = ['customer_transactions' => ['ct'], 'reseller_transactions' => ['rt'], 'vendor_transactions' => ['vt'], 'stock_movements' => ['stm'], 'product_sales' => ['ps'],
            'hotspot_voucher_sales' => ['hv'], 'customer_devices' => ['cd'], 'vouchers' => ['v'], 'settlements' => ['set'], 'dedicated_invoices' => ['di'], 'dedicated_payments' => ['dp']];
        $out = [];
        foreach ($prefixes as $table => $names) {
            foreach (array_keys($this->extra[$table] ?? []) as $id) {
                foreach ($names as $name) {
                    $out[] = "{$name}:{$id}";
                }
            }
        }

        return $out;
    }

    private function journals(array $sources): void
    {
        $ids = [];
        foreach (array_chunk($sources, 200) as $chunk) {
            $ids = [...$ids, ...DB::table('journal_entries')->where(function ($q) use ($chunk) {
                $q->whereIn('source', $chunk);
                foreach ($chunk as $source) {
                    $q->orWhere('source', 'like', "{$source}:%");
                }
            })->pluck('id')->all()];
        }
        foreach (['customer' => 'customers', 'reseller' => 'resellers', 'vendor' => 'vendors', 'employee' => 'employees', 'user' => 'users'] as $type => $table) {
            $ids = [...$ids, ...DB::table('journal_lines')->where('party_type', $type)->where(fn ($q) => $this->gone($q, 'party_id', $table))->pluck('journal_entry_id')->all()];
        }
        $this->take('journal_entries', array_unique($ids));
        foreach (array_chunk(array_unique($ids), 1000) as $chunk) {
            DB::table('journal_lines')->whereIn('journal_entry_id', $chunk)->delete();
        }
    }

    private function loose(array $manifest): void
    {
        $users = fn ($q) => $this->gone($q, 'notifiable_id', 'users');
        DB::table('notifications')->where($users)->delete();
        DB::table('notifications')->whereIn('id', $manifest['notifications'] ?? [])->delete();
        DB::table('model_has_roles')->where(fn ($q) => $this->gone($q, 'model_id', 'users'))->delete();
        DB::table('model_has_permissions')->where(fn ($q) => $this->gone($q, 'model_id', 'users'))->delete();
        DB::table('sessions')->where(fn ($q) => $this->gone($q, 'user_id', 'users'))->delete();
        DB::table('outage_customers')->where(fn ($q) => $this->gone($q, 'customer_id', 'customers'))->orWhere(fn ($q) => $this->gone($q, 'outage_id', 'outages'))->delete();
        DB::table('notification_logs')->where('to', 'like', '88'.Demo::MOBILE.'%')->delete(); // ডেমো নম্বরে পাঠানো টেস্ট SMS
        foreach (['order' => 'work_orders', 'request' => 'connection_requests', 'service' => 'service_requests'] as $type => $table) {
            DB::table('field_events')->where('subject_type', $type)->where(fn ($q) => $this->gone($q, 'subject_id', $table))->delete();
        }
        // ডেমোর পরে ডেমো জিনিসের নামে ওঠা অ্যালার্ট
        foreach (['ticket.sla.' => 'tickets', 'stock:low:' => 'products', 'router:offline:' => 'routers', 'device:offline:' => 'network_devices'] as $prefix => $table) {
            $bad = DB::table('alerts')->where('key', 'like', $prefix.'%')->get(['id', 'key'])->filter(function ($a) use ($prefix, $table) {
                $id = (int) substr($a->key, strlen($prefix));

                return DB::table($table)->where('id', $id)->where(fn ($q) => $this->gone($q, 'id', $table))->exists();
            });
            DB::table('alerts')->whereIn('id', $bad->pluck('id'))->delete();
        }
    }

    // ── সেটিংস, ফাইল ও নম্বর ─────────────────────────────

    private function settings(array $manifest): void
    {
        foreach ($manifest['settings'] ?? [] as $s) {
            if (Setting::get($s['group'], $s['key']) != $s['new']) {
                continue; // মালিক পরে নিজে বদলেছেন
            }
            $s['had'] ? Setting::withoutEvents(fn () => Setting::put($s['group'], $s['key'], $s['old'])) : DB::table('settings')->where('group', $s['group'])->where('key', $s['key'])->delete();
        }
        DB::table('settings')->where('group', Demo::GROUP)->delete();
        foreach (AutoPoster::SOURCES as $key => $model) {
            $last = (int) DB::table((new $model)->getTable())->max('id');
            DB::table('settings')->where('group', 'accounts_sync')->where('key', $key)->update(['value' => json_encode($last)]);
        }
        Cache::forget('settings.raw');
    }

    /** @return array{local: list<string>, btrc: list<string>} */
    private function files(array $manifest): array
    {
        $local = array_map(fn ($image) => "cms/{$image}", $manifest['images'] ?? []);
        foreach (self::FILES as $table => $column) {
            $local = [...$local, ...DB::table($table)->whereNotNull($column)->where(fn ($q) => $this->gone($q, 'id', $table))->pluck($column)->all()];
        }

        return ['local' => $local, 'btrc' => isset($this->range['log_archives'])
            ? DB::table('log_archives')->where(fn ($q) => $this->gone($q, 'id', 'log_archives'))->pluck('file')->all() : []];
    }

    /** পরের কাস্টমার, বিল, রসিদ আবার আগের নম্বর থেকে শুরু হোক */
    private function resetCounters(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        foreach (array_keys($this->range + $this->extra) as $table) {
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = 1"); // InnoDB নিজে শেষ id এর পরেরটা ধরে
        }
    }
}
