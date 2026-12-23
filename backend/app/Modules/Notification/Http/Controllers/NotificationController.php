<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** প্রতিটা ইউজারের নিজের নোটিফিকেশন (Studio, স্টাফ, রিসেলার — বেল ও আর্কাইভ) */
class NotificationController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $user->notifications()->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return $this->ok($page->getCollection()->map(fn (DatabaseNotification $n) => [
            'id' => $n->id, 'kind' => $n->data['kind'] ?? null, 'title' => $n->data['title'] ?? '', 'body' => $n->data['body'] ?? null,
            'link' => $n->data['link'] ?? null, 'read_at' => $n->read_at?->toIso8601String(), 'created_at' => $n->created_at?->toIso8601String(),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'unread' => $user->unreadNotifications()->count()]);
    }

    /** id দিলে সেটা, না দিলে সব পড়া হয়েছে */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => ['nullable', 'uuid']]);
        $query = $request->user()->unreadNotifications();
        if (! empty($data['id'])) {
            $query->whereKey($data['id']);
        }
        $query->update(['read_at' => now()]);

        return $this->ok(['unread' => $request->user()->unreadNotifications()->count()]);
    }
}
