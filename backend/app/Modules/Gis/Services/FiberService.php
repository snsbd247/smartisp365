<?php

namespace App\Modules\Gis\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\FiberCore;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Models\Splice;
use App\Modules\Gis\Models\Splitter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** ক্যাবল, কোর, স্প্লিটার ও জোড়ার সব লেখা এখান দিয়ে */
final class FiberService
{
    /** কিসের সাথে কী জোড়া যায় */
    private const PAIRS = ['core-core', 'core-pon', 'core-sin', 'core-sout', 'core-svc', 'pon-sin', 'pon-svc', 'sin-sout', 'sout-svc'];

    public function saveCable(FiberCable $cable, array $data, User $by): FiberCable
    {
        return DB::transaction(function () use ($cable, $data, $by) {
            if ($cable->exists) {
                FiberCable::whereKey($cable->id)->lockForUpdate()->first();
                $moved = array_diff_assoc(array_intersect_key($data, ['from_node_id' => 1, 'to_node_id' => 1]), $cable->only(['from_node_id', 'to_node_id']));
                if ($moved && $this->usedCores($cable) > 0) {
                    throw new ConflictHttpException('কোর জোড়া লাগানো আছে, তাই ক্যাবলের মাথা বদলানো যাবে না');
                }
            } else {
                $from = MapNode::findOrFail($data['from_node_id']);
                $cable->fill(['branch_id' => $from->branch_id, 'created_by' => $by->id]);
            }
            $cable->fill($data)->save();
            $this->syncCores($cable);

            return $cable->refresh();
        });
    }

    public function deleteCable(FiberCable $cable): void
    {
        DB::transaction(function () use ($cable) {
            if ($used = $this->usedCores($cable)) {
                throw new ConflictHttpException("{$used}টা কোর জোড়া লাগানো আছে, আগে সেগুলো খুলুন");
            }
            $cable->delete();
        });
    }

    /** মাঝপথে ক্যাবল কেটে নতুন জায়গা বসানো: দুই টুকরো হয়, আগের সব লাইন নতুন জায়গায় একই নম্বরে জোড়া থাকে */
    public function split(FiberCable $cable, MapNode $node, User $by): FiberCable
    {
        if (in_array($node->id, [$cable->from_node_id, $cable->to_node_id], true)) {
            throw ValidationException::withMessages(['node_id' => 'ক্যাবলের মাথা ছাড়া মাঝের একটা জায়গা বাছুন']);
        }

        return DB::transaction(function () use ($cable, $node, $by) {
            FiberCable::whereKey($cable->id)->lockForUpdate()->first();
            [$first, $second] = $this->cutPath($cable->line(), [$node->lat, $node->lng]);
            $to = $cable->to_node_id;
            $ratio = $cable->length_m ? FiberCable::measure([...$first, [$node->lat, $node->lng]]) / max(1, FiberCable::measure($cable->line())) : null;
            $length = $cable->length_m;
            $rest = FiberCable::create(['name' => mb_substr($cable->name, 0, 96).' (২)', 'from_node_id' => $node->id, 'to_node_id' => $to, 'path' => array_slice($second, 0, -1),
                'length_m' => $ratio === null ? null : max(1, (int) round($length * (1 - min(1, $ratio)))), 'created_by' => $by->id] + $cable->only(['branch_id', 'core_count', 'status', 'notes']));
            $cable->update(['to_node_id' => $node->id, 'path' => array_slice($first, 1), 'length_m' => $ratio === null ? null : max(1, (int) round($length * min(1, $ratio)))]);
            $this->syncCores($rest);
            $new = $rest->cores()->pluck('id', 'number');
            foreach ($cable->cores as $core) {
                FiberCore::whereKey($new[$core->number])->update($core->only(['status', 'note']));
                $far = DB::table('splice_ends')->where('map_node_id', $to)->where('end_key', "core:{$core->id}")->update(['end_key' => 'core:'.$new[$core->number]]);
                $near = DB::table('splice_ends')->where('map_node_id', $cable->from_node_id)->where('end_key', "core:{$core->id}")->exists();
                if ($far || $near) {
                    $this->join($node, "core:{$core->id}", 'core:'.$new[$core->number], $by);
                }
            }
            AuditLogger::log('cable_split', $cable, [], ['node' => $node->name, 'new' => $rest->name]);

            return $rest;
        });
    }

    public function splice(MapNode $node, string $a, string $b, User $by, ?string $note = null): Splice
    {
        if ($a === $b) {
            throw ValidationException::withMessages(['b' => 'একই মাথা নিজের সাথে জোড়া যায় না']);
        }

        return DB::transaction(function () use ($node, $a, $b, $by, $note) {
            $names = [$this->checkEnd($node, $a), $this->checkEnd($node, $b)];
            $types = array_map(fn ($k) => strtok($k, ':'), [$a, $b]);
            sort($types);
            // স্প্লিটারের আউটপুট নিজেরই ইনপুটে জোড়া মানে ঘুরে আসা
            if (! in_array(implode('-', $types), self::PAIRS, true) || ($types === ['sin', 'sout'] && explode(':', $a)[1] === explode(':', $b)[1])) {
                throw ValidationException::withMessages(['b' => 'এই দুটো জোড়া যায় না']);
            }
            $splice = $this->join($node, $a, $b, $by, $note);
            AuditLogger::log('fiber_joined', $node, [], ['a' => $names[0], 'b' => $names[1]]);

            return $splice;
        });
    }

    public function unsplice(Splice $splice): void
    {
        DB::transaction(function () use ($splice) {
            $node = $splice->node;
            $names = array_values($this->labels($splice->ends()));
            $splice->delete(); // মাথাগুলো cascade
            AuditLogger::log('fiber_unjoined', $node, ['a' => $names[0] ?? null, 'b' => $names[1] ?? null]);
        });
    }

    /** দুই ক্যাবলের একই নম্বরের ফাঁকা কোরগুলো একবারে জোড়া (যে ক্যাবল এখানে এসে সোজা চলে গেছে) */
    public function through(MapNode $node, FiberCable $a, FiberCable $b, User $by): int
    {
        foreach ([$a, $b] as $cable) {
            if (! in_array($node->id, [$cable->from_node_id, $cable->to_node_id], true)) {
                throw ValidationException::withMessages(['cable_b' => 'ক্যাবলটা এখানে আসেনি']);
            }
        }
        if ($a->id === $b->id) {
            throw ValidationException::withMessages(['cable_b' => 'দুটো আলাদা ক্যাবল বাছুন']);
        }

        return DB::transaction(function () use ($node, $a, $b, $by) {
            $busy = DB::table('splice_ends')->where('map_node_id', $node->id)->pluck('end_key')->flip();
            $right = $b->cores()->where('status', '!=', 'broken')->pluck('id', 'number');
            $count = 0;
            foreach ($a->cores()->where('status', '!=', 'broken')->orderBy('number')->get() as $core) {
                $other = $right[$core->number] ?? null;
                if ($other && ! isset($busy["core:{$core->id}"]) && ! isset($busy["core:{$other}"])) {
                    $this->join($node, "core:{$core->id}", "core:{$other}", $by);
                    $count++;
                }
            }
            if ($count) {
                AuditLogger::log('fiber_joined', $node, [], ['a' => $a->name, 'b' => $b->name, 'cores' => $count]);
            }

            return $count;
        });
    }

    public function deleteSplitter(Splitter $splitter): void
    {
        DB::transaction(function () use ($splitter) {
            if (DB::table('splice_ends')->where('map_node_id', $splitter->map_node_id)->where(fn ($q) => $q->where('end_key', "sin:{$splitter->id}")->orWhere('end_key', 'like', "sout:{$splitter->id}:%"))->exists()) {
                throw new ConflictHttpException('স্প্লিটারে লাইন জোড়া আছে, আগে সেগুলো খুলুন');
            }
            $splitter->delete();
        });
    }

    public function deleteNode(MapNode $node): void
    {
        DB::transaction(function () use ($node) {
            if (FiberCable::withoutGlobalScope('branch')->where(fn ($q) => $q->where('from_node_id', $node->id)->orWhere('to_node_id', $node->id))->exists()) {
                throw new ConflictHttpException('এখানে ক্যাবল আছে, আগে সেগুলো সরান');
            }
            if ($node->splitters()->exists() || Splice::where('map_node_id', $node->id)->exists()) {
                throw new ConflictHttpException('এখানে স্প্লিটার বা জোড়া আছে, আগে সেগুলো সরান');
            }
            $node->delete();
        });
    }

    /** মাথার নাম মানুষের ভাষায় */
    public function describe(string $key): string
    {
        return $this->labels([$key])[$key];
    }

    /**
     * অনেক মাথার নাম একবারে। যে কাস্টমার দেখার অনুমতি নেই তার নাম আসে না।
     *
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public function labels(array $keys): array
    {
        $ids = [];
        foreach ($keys as $key) {
            [$type, $id] = explode(':', $key, 3) + [1 => ''];
            $ids[$type][] = (int) $id;
        }
        $cores = FiberCore::with('cable')->findMany($ids['core'] ?? [])->keyBy('id');
        $splitters = Splitter::findMany([...$ids['sin'] ?? [], ...$ids['sout'] ?? []])->keyBy('id');
        $services = isset($ids['svc']) && Auth::user()?->can('customers.view') ? CustomerService::with('customer')->findMany($ids['svc'])->keyBy('id') : collect();
        $labels = [];
        foreach ($keys as $key) {
            [$type, $id, $port] = array_pad(explode(':', $key, 3), 3, null);
            $labels[$key] = match ($type) {
                'core' => isset($cores[$id]) ? "{$cores[$id]->cable?->name} কোর {$cores[$id]->number}" : $key,
                'sin' => ($splitters[$id]->name ?? $key).' (ইনপুট)',
                'sout' => ($splitters[$id]->name ?? $key)." পোর্ট {$port}",
                'pon' => 'PON '.substr($key, 4),
                'svc' => isset($services[$id]) ? "{$services[$id]->customer?->code} {$services[$id]->customer?->name}" : "কানেকশন #{$id}",
                default => $key,
            };
        }

        return $labels;
    }

    private function join(MapNode $node, string $a, string $b, User $by, ?string $note = null): Splice
    {
        $splice = Splice::create(['map_node_id' => $node->id, 'note' => $note, 'created_by' => $by->id]);
        try {
            DB::table('splice_ends')->insert(array_map(fn ($k) => ['splice_id' => $splice->id, 'map_node_id' => $node->id, 'end_key' => $k], [$a, $b]));
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('এই মাথায় আগেই জোড়া আছে, আগে সেটা খুলুন');
        }

        return $splice;
    }

    /** মাথাটা সত্যিই এই জায়গায় আছে কি না */
    private function checkEnd(MapNode $node, string $key): string
    {
        $bad = fn (string $why) => throw ValidationException::withMessages(['b' => $why]);
        [$type, $id, $port] = array_pad(explode(':', $key, 3), 3, null);
        if ($type === 'core') {
            $core = FiberCore::with('cable')->find((int) $id);
            if (! $core?->cable || $core->cable->deleted_at || ! in_array($node->id, [$core->cable->from_node_id, $core->cable->to_node_id], true)) {
                $bad('কোরটা এই জায়গায় আসেনি');
            }
            if ($core->status === 'broken') {
                $bad("কোর {$core->number} নষ্ট লেখা আছে");
            }
        } elseif ($type === 'sin' || $type === 'sout') {
            $splitter = Splitter::where('map_node_id', $node->id)->find((int) $id);
            if (! $splitter || ($type === 'sout' && ((string) (int) $port !== $port || $port < 1 || $port > $splitter->ratio))) {
                $bad('স্প্লিটারের এই পোর্ট এখানে নেই');
            }
        } elseif ($type === 'pon') {
            if ($node->type !== 'olt' || trim(substr($key, 4)) === '' || mb_strlen($key) > 60) {
                $bad('PON পোর্ট শুধু OLT তে থাকে');
            }
        } elseif ($type === 'svc') {
            CustomerService::lockForUpdate()->find((int) $id) ?? $bad('কানেকশনটা পাওয়া যায়নি');
            if (DB::table('splice_ends')->where('end_key', $key)->where('map_node_id', '!=', $node->id)->exists()) {
                $bad("{$this->describe($key)} অন্য জায়গায় জোড়া আছে, আগে সেটা খুলুন");
            }
        } else {
            $bad('ভুল মাথা');
        }

        return $this->describe($key);
    }

    private function usedCores(FiberCable $cable): int
    {
        return DB::table('splice_ends')->whereIn('end_key', $cable->cores()->pluck('id')->map(fn ($id) => "core:{$id}"))->distinct()->count('end_key');
    }

    private function syncCores(FiberCable $cable): void
    {
        $have = $cable->cores()->pluck('id', 'number');
        $extra = $have->filter(fn ($id, $number) => $number > $cable->core_count);
        if ($extra->isNotEmpty()) {
            if (DB::table('splice_ends')->whereIn('end_key', $extra->map(fn ($id) => "core:{$id}"))->exists()) {
                throw new ConflictHttpException('যে কোরগুলো বাদ যাবে সেখানে জোড়া আছে, আগে খুলুন');
            }
            FiberCore::whereKey($extra->values())->delete();
        }
        $rows = [];
        for ($n = 1; $n <= $cable->core_count; $n++) {
            if (! isset($have[$n])) {
                $rows[] = ['fiber_cable_id' => $cable->id, 'number' => $n];
            }
        }
        FiberCore::insert($rows);
    }

    /** রাস্তার সবচেয়ে কাছের অংশে ভাগ: [শুরু…, …শেষ], ভাগের বিন্দু ছাড়া */
    private function cutPath(array $line, array $point): array
    {
        $best = [PHP_INT_MAX, 0];
        $k = cos(deg2rad($point[0]));
        for ($i = 0; $i < count($line) - 1; $i++) {
            [$ax, $ay, $bx, $by] = [$line[$i][1] * $k, $line[$i][0], $line[$i + 1][1] * $k, $line[$i + 1][0]];
            [$dx, $dy] = [$bx - $ax, $by - $ay];
            $len = $dx ** 2 + $dy ** 2;
            $t = $len > 0 ? max(0, min(1, (($point[1] * $k - $ax) * $dx + ($point[0] - $ay) * $dy) / $len)) : 0;
            $d = ($ax + $t * $dx - $point[1] * $k) ** 2 + ($ay + $t * $dy - $point[0]) ** 2;
            if ($d < $best[0]) {
                $best = [$d, $i];
            }
        }

        return [array_slice($line, 0, $best[1] + 1), array_slice($line, $best[1] + 1)];
    }
}
