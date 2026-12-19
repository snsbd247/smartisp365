<?php

namespace App\Modules\Backup\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Backup\Http\Resources\BackupResource;
use App\Modules\Backup\Jobs\RunBackup;
use App\Modules\Backup\Models\Backup;
use App\Modules\Backup\Models\RestoreTest;
use App\Modules\Backup\Services\BackupService;
use App\Modules\Backup\Support\BackupKey;
use App\Modules\Backup\Support\Drive;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Services\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Studio → সেটিংস → ব্যাকআপ */
class BackupController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.type' => ['nullable', 'in:database,files'],
            'filter.status' => ['nullable', 'in:running,success,failed,deleted'],
        ])['filter'] ?? [];

        $backups = Backup::with('creator')
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated($backups, BackupResource::class);
    }

    public function status(BackupService $service, Drive $drive, Telegram $telegram): JsonResponse
    {
        $key = BackupKey::get();
        $heartbeat = Cache::get('scheduler.heartbeat');
        $test = RestoreTest::latest('id')->first();

        return $this->ok([
            'key_created' => $key !== null,
            'key_fingerprint' => $key ? BackupKey::fingerprint($key) : null,
            'scheduler_running' => $heartbeat !== null && $heartbeat > now()->subMinutes(5)->timestamp,
            'last_success_at' => $service->lastSuccess()?->started_at->toIso8601String(),
            'is_stale' => $service->isStale(),
            'next_at' => $key ? $service->nextAt()->toIso8601String() : null,
            'running' => Backup::where('status', 'running')->exists(),
            'drive_connected' => $drive->connected(),
            'drive_usage' => Cache::get(BackupService::USAGE_CACHE),
            'pending_uploads' => Backup::successful()->whereNull('drive_path')->whereNull('local_deleted_at')->count(),
            'local_bytes' => (int) Backup::successful()->whereNull('local_deleted_at')->sum('size_bytes'),
            'restore_test' => $test ? [
                'status' => $test->status, 'tested_at' => Carbon::parse($test->tested_at)->toIso8601String(),
                'tables_count' => $test->tables_count, 'rows_checked' => $test->rows_checked, 'error' => $test->error,
            ] : null,
            'telegram_configured' => $telegram->configured(),
            'retention_days' => config('backup.retention_days'),
            'local_retention_days' => config('backup.local_retention_days'),
            'interval_hours' => config('backup.interval_hours'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (BackupKey::get() === null) {
            return $this->fail('আগে encryption key তৈরি করুন', 409);
        }
        RunBackup::dispatch($request->user()->id);
        AuditLogger::log('backup_requested');

        return $this->ok(null, 'ব্যাকআপ ১ মিনিটের মধ্যে শুরু হবে', [], 202);
    }

    /** এনক্রিপ্টেড ফাইলই নামে; খুলতে key লাগবে */
    public function download(Backup $backup): BinaryFileResponse|JsonResponse
    {
        if (! $file = $backup->localFile()) {
            return $this->fail('এই ব্যাকআপের লোকাল কপি নেই। Google Drive থেকে নামান।', 404);
        }
        AuditLogger::log('backup_downloaded', $backup, [], ['name' => $backup->file_name]);

        return response()->download($file, $backup->started_at->format('Y-m-d_').$backup->file_name, ['Cache-Control' => 'no-store']);
    }

    public function createKey(Request $request): JsonResponse
    {
        $this->confirmSuperAdmin($request);
        if (BackupKey::get() !== null) {
            return $this->fail('Encryption key আগেই তৈরি করা আছে', 409);
        }
        $key = BackupKey::create();
        AuditLogger::log('backup_key_created', null, [], ['fingerprint' => BackupKey::fingerprint($key)]);

        return $this->keyResponse($key, 'Encryption key তৈরি হয়েছে');
    }

    public function revealKey(Request $request): JsonResponse
    {
        $this->confirmSuperAdmin($request);
        $key = BackupKey::get();
        if ($key === null) {
            return $this->fail('এখনো key তৈরি হয়নি', 404);
        }
        AuditLogger::log('backup_key_viewed', null, [], ['fingerprint' => BackupKey::fingerprint($key)]);

        return $this->keyResponse($key);
    }

    private function confirmSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $password = $request->validate(['password' => ['required', 'string', 'max:255']])['password'];
        if (! Hash::check($password, $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'পাসওয়ার্ড সঠিক নয়']);
        }
    }

    private function keyResponse(string $key, string $message = ''): JsonResponse
    {
        return $this->ok(['key' => $key, 'fingerprint' => BackupKey::fingerprint($key)], $message)->header('Cache-Control', 'no-store');
    }
}
