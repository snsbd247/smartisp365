<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Portal\Models\MediaServer;
use App\Modules\Portal\Models\PortalNotice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → SMS ও পোর্টাল → নোটিশ ও সার্ভার (`portal.manage`); রিসেলার প্যানেলের নোটিশ */
class NoticeController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $notices = PortalNotice::with(['creator:id,name'])
            ->when($user->branch_id !== null, fn ($q) => $q->where('branch_id', $user->branch_id))
            ->latest('id')->get();

        return $this->ok([
            'notices' => $notices->map(fn (PortalNotice $n) => $n->only(['id', 'title', 'body', 'type', 'panel', 'branch_id', 'zone_id', 'area_id', 'is_active']) + [
                'starts_at' => $n->starts_at?->toIso8601String(), 'ends_at' => $n->ends_at?->toIso8601String(),
                'live' => $n->is_active && (! $n->starts_at || $n->starts_at->isPast()) && (! $n->ends_at || $n->ends_at->isFuture()),
                'by' => $n->creator?->name, 'created_at' => $n->created_at?->toIso8601String(),
            ]),
            'media' => MediaServer::orderBy('sort')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $notice = PortalNotice::create($this->notice($request) + ['created_by' => $request->user()->id]);

        return $this->ok(['id' => $notice->id], 'নোটিশ যোগ হয়েছে', [], 201);
    }

    public function update(Request $request, PortalNotice $notice): JsonResponse
    {
        $this->own($request, $notice);
        $notice->update($this->notice($request));

        return $this->ok(null, 'নোটিশ সংরক্ষণ হয়েছে');
    }

    public function destroy(Request $request, PortalNotice $notice): JsonResponse
    {
        $this->own($request, $notice);
        $notice->delete();

        return $this->ok(null, 'নোটিশ মুছে ফেলা হয়েছে');
    }

    public function storeMedia(Request $request): JsonResponse
    {
        $this->global($request);
        $server = MediaServer::create($this->media($request));

        return $this->ok(['id' => $server->id], 'সার্ভার যোগ হয়েছে', [], 201);
    }

    public function updateMedia(Request $request, MediaServer $server): JsonResponse
    {
        $this->global($request);
        $server->update($this->media($request));

        return $this->ok(null, 'সার্ভার সংরক্ষণ হয়েছে');
    }

    public function destroyMedia(Request $request, MediaServer $server): JsonResponse
    {
        $this->global($request);
        $server->delete();

        return $this->ok(null, 'সার্ভার মুছে ফেলা হয়েছে');
    }

    /** রিসেলার প্যানেলের নোটিশ (ব্রাঞ্চের বা সবার জন্য) */
    public function reseller(Request $request): JsonResponse
    {
        $branch = $request->user()->reseller?->branch_id ?? $request->user()->branch_id;
        $notices = PortalNotice::live()->for('reseller')->at($branch, null, null)->latest('id')->limit(30)->get();

        return $this->ok([
            'marquee' => $notices->where('type', 'marquee')->pluck('title')->values(),
            'notices' => $notices->where('type', 'notice')->map(fn ($n) => [
                'id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'at' => ($n->starts_at ?? $n->created_at)?->toIso8601String(),
            ])->values(),
        ]);
    }

    private function notice(Request $request): array
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:3000'],
            'type' => ['required', Rule::in(PortalNotice::TYPES)],
            'panel' => ['required', Rule::in(PortalNotice::PANELS)],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'zone_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['title.required' => 'শিরোনাম লিখুন', 'ends_at.after_or_equal' => 'শেষের সময় শুরুর পরে দিন']);
        // এলাকা → জোন → ব্রাঞ্চ মিলিয়ে নেওয়া
        $area = empty($data['area_id']) ? null : Area::findOrFail($data['area_id']);
        $zone = $area ? Zone::findOrFail($area->zone_id) : (empty($data['zone_id']) ? null : Zone::findOrFail($data['zone_id']));
        $branch = $zone?->branch_id ?? ($data['branch_id'] ?? null);
        if ($user->branch_id !== null) {
            if ($branch !== null && $branch !== $user->branch_id) {
                throw ValidationException::withMessages(['branch_id' => 'নিজের ব্রাঞ্চের বাইরে নোটিশ দেওয়া যায় না']);
            }
            $branch = $user->branch_id; // ব্রাঞ্চের ইউজারের নোটিশ শুধু সেই ব্রাঞ্চে
        }

        return ['branch_id' => $branch, 'zone_id' => $zone?->id, 'area_id' => $area?->id, 'is_active' => $data['is_active'] ?? true]
            + array_intersect_key($data, array_flip(['title', 'body', 'type', 'panel', 'starts_at', 'ends_at']))
            + ['body' => null, 'starts_at' => null, 'ends_at' => null];
    }

    private function media(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:255', 'regex:#^(https?|ftp)://#i'],
            'type' => ['required', Rule::in(MediaServer::TYPES)],
            'note' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'integer', 'between:0,999'],
            'is_active' => ['sometimes', 'boolean'], 'on_website' => ['sometimes', 'boolean'],
        ], ['url.regex' => 'http://, https:// বা ftp:// দিয়ে শুরু করুন']) + ['sort' => 0, 'is_active' => true];
    }

    private function own(Request $request, PortalNotice $notice): void
    {
        $branch = $request->user()->branch_id;
        abort_if($branch !== null && $notice->branch_id !== $branch, 403, 'এই নোটিশ আপনার ব্রাঞ্চের নয়');
    }

    /** সার্ভারের লিংক সব কাস্টমারের — শুধু সব ব্রাঞ্চের ইউজার বদলাতে পারেন */
    private function global(Request $request): void
    {
        abort_if($request->user()->branch_id !== null, 403, 'সার্ভারের লিংক শুধু প্রধান অফিস বদলাতে পারে');
    }
}
