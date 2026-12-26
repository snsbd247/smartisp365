<?php

namespace App\Modules\Gis\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Models\Splice;
use App\Modules\Gis\Models\Splitter;
use App\Modules\Gis\Services\FiberService;
use App\Modules\Gis\Services\GisView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** একটা জায়গার ভেতরের স্প্লিটার ও জোড়া; প্রতি লেখার পর জায়গার নতুন ছবি ফেরত যায় */
class SpliceController extends Controller
{
    use ApiResponse;

    public function __construct(private GisView $view, private FiberService $fiber) {}

    public function splitters(Request $request): JsonResponse
    {
        $search = trim((string) ($request->validate(['filter.search' => ['nullable', 'string', 'max:100']])['filter']['search'] ?? ''));
        $page = Splitter::with('node:id,name,type')->whereHas('node')
            ->when($search, fn (Builder $q) => $q->where(fn ($q) => $q->where('name', 'like', $like = '%'.addcslashes($search, '%_\\').'%')->orWhereHas('node', fn ($n) => $n->where('name', 'like', $like))))
            ->orderBy('name')->orderBy('id')->paginate($this->perPage($request));
        $keys = DB::table('splice_ends')->whereIn('map_node_id', $page->pluck('map_node_id'))->where('end_key', 'like', 's%')->pluck('end_key');

        return $this->ok($page->getCollection()->map(fn (Splitter $s) => $s->only(['id', 'name', 'ratio', 'notes']) + [
            'node' => $s->node->only(['id', 'name', 'type']), 'has_input' => $keys->contains("sin:{$s->id}"),
            'used' => $keys->filter(fn ($k) => str_starts_with($k, "sout:{$s->id}:"))->count(), 'loss' => Splitter::LOSS[$s->ratio],
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function storeSplitter(Request $request, int $node): JsonResponse
    {
        $node = MapNode::findOrFail($node);
        $node->splitters()->create($this->splitterData($request));

        return $this->ok($this->view->node($node), 'স্প্লিটার যোগ হয়েছে', [], 201);
    }

    public function updateSplitter(Request $request, int $splitter): JsonResponse
    {
        $splitter = Splitter::whereHas('node')->findOrFail($splitter);
        $data = $this->splitterData($request);
        $last = DB::table('splice_ends')->where('end_key', 'like', "sout:{$splitter->id}:%")->pluck('end_key')->map(fn ($k) => (int) explode(':', $k)[2])->max();
        if ($last > $data['ratio']) {
            throw new ConflictHttpException("পোর্ট {$last} এ লাইন আছে, আগে সেটা খুলুন");
        }
        $splitter->update($data);

        return $this->ok($this->view->node($splitter->node), 'সংরক্ষণ হয়েছে');
    }

    public function destroySplitter(int $splitter): JsonResponse
    {
        $splitter = Splitter::whereHas('node')->findOrFail($splitter);
        $this->fiber->deleteSplitter($splitter);

        return $this->ok($this->view->node($splitter->node), 'স্প্লিটার মুছে ফেলা হয়েছে');
    }

    public function store(Request $request, int $node): JsonResponse
    {
        $data = $request->validate(['a' => ['required', 'string', 'max:60'], 'b' => ['required', 'string', 'max:60'], 'note' => ['nullable', 'string', 'max:200']], ['b.required' => 'কার সাথে জোড়া তা বাছুন']);
        $node = MapNode::findOrFail($node);
        $this->fiber->splice($node, $data['a'], $data['b'], $request->user(), $data['note'] ?? null);

        return $this->ok($this->view->node($node), 'জোড়া লেখা হয়েছে', [], 201);
    }

    public function through(Request $request, int $node): JsonResponse
    {
        $data = $request->validate(['cable_a' => ['required', 'integer'], 'cable_b' => ['required', 'integer']]);
        $node = MapNode::findOrFail($node);
        $find = fn (int $id) => FiberCable::withoutGlobalScope('branch')->findOrFail($id);
        $count = $this->fiber->through($node, $find($data['cable_a']), $find($data['cable_b']), $request->user());

        return $this->ok($this->view->node($node), $count ? "{$count}টা কোর জোড়া লেখা হয়েছে" : 'একই নম্বরের ফাঁকা কোর পাওয়া যায়নি');
    }

    public function destroy(int $splice): JsonResponse
    {
        $splice = Splice::whereHas('node')->findOrFail($splice);
        $this->fiber->unsplice($splice);

        return $this->ok($this->view->node($splice->node), 'জোড়া খোলা হয়েছে');
    }

    private function splitterData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100'], 'ratio' => ['required', 'integer', Rule::in(array_keys(Splitter::LOSS))], 'notes' => ['nullable', 'string', 'max:300']], ['name.required' => 'নাম লিখুন']);
    }
}
