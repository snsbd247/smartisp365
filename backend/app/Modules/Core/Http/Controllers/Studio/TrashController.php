<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\TrashItem;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Trash;
use App\Modules\Core\Services\UserAccess;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → সেটিংস → রিসাইকেল বিন; যে যা মুছতে পারে সে তা দেখে ও ফেরত আনতে পারে */
class TrashController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.type' => ['nullable', Rule::in(array_keys(Trash::TYPES))], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        $page = $this->visible($request)->with('user:id,name')
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where('label', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (TrashItem $i) => $i->only(['id', 'type', 'label']) + [
            'by' => $i->user?->name, 'deleted_at' => $i->created_at->toIso8601String(), 'until' => $i->created_at->addDays(Trash::DAYS)->toDateString(),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'types' => Trash::typesFor($request->user())]);
    }

    public function restore(Request $request, int $id, UserAccess $access): JsonResponse
    {
        $item = $this->visible($request)->findOrFail($id);
        $user = $item->type === 'user' ? User::withTrashed()->find($item->model_id) : null;
        abort_if($user && ! $access->canManage($request->user(), $user), 403, 'আপনার চেয়ে বেশি অনুমতির ইউজার ফেরত আনা যাবে না');

        return $this->ok(null, Trash::restore($item));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $item = $this->visible($request)->findOrFail($id);
        Trash::forget($item);
        AuditLogger::log('trash_emptied', null, ['name' => $item->label, 'type' => $item->type]);

        return $this->ok(null, 'একেবারে মুছে ফেলা হয়েছে');
    }

    private function visible(Request $request): Builder
    {
        $user = $request->user();

        return TrashItem::whereIn('type', Trash::typesFor($user))
            ->when($user->branch_id !== null, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->when($user->locationScope(), fn ($q) => $q->where('deleted_by', $user->id)); // জোন/এলাকায় সীমিত: শুধু নিজের মোছা
    }
}
