<?php

namespace App\Modules\Field\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Location;
use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Models\Customer;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\FieldEvent;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Notification\Services\Notify;
use App\Modules\Notification\Services\OtpService;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Notification\Services\SmsSettings;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Services\TicketService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * ওয়ার্ক অর্ডারের সব নিয়ম: তৈরি → দায়িত্ব → check-in → ছবি/মালামাল → (OTP) → শেষ।
 * সার্ভে ও লাইন বসানোর কাজ শেষ হলে আবেদন এগোয়, মেরামত শেষ হলে টিকেট সমাধান হয়।
 */
final class WorkOrderService
{
    public const MAX_PHOTOS = 10;

    public function __construct(private OtpService $otp, private TicketService $tickets) {}

    /**
     * @param  array<string, mixed>  $data  type, title, description, customer_id / ticket_id / contact_*, assigned_to, scheduled_at, is_urgent
     * @param  array<string, mixed>  $place  কাজটা কাস্টমারের এখনকার ঠিকানায় না হলে (লাইন সরানো): address, lat, lng, zone_id, area_id
     */
    public function create(array $data, User $by, ?ConnectionRequest $request = null, array $place = []): WorkOrder
    {
        $ticket = empty($data['ticket_id']) ? null : Ticket::findOrFail($data['ticket_id']);
        $customer = $request ? $request->customer : ($ticket?->customer_id ? Customer::findOrFail($ticket->customer_id)
            : (empty($data['customer_id']) ? null : Customer::findOrFail($data['customer_id'])));
        if ($data['type'] === 'installation' && ! $request && ! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'লাইন বসানোর কাজে কাস্টমার বাছুন, অথবা আবেদন থেকে কাজ খুলুন']);
        }
        $from = $request ?? $customer ?? $ticket;
        $location = $from ? $from->only(['branch_id', 'zone_id', 'area_id', 'reseller_id']) : Location::resolve($data, $by);
        $contact = match (true) {
            $request !== null, $customer !== null => [
                'contact_name' => ($customer ?? $request)->name, 'contact_mobile' => ($customer ?? $request)->mobile, 'address' => ($customer ?? $request)->address,
                'lat' => $customer?->lat ?? $request?->lat, 'lng' => $customer?->lng ?? $request?->lng,
            ],
            default => array_intersect_key($data, array_flip(['contact_name', 'contact_mobile', 'address', 'lat', 'lng'])),
        };
        $title = trim((string) ($data['title'] ?? '')) ?: ($ticket?->subject ?? WorkOrder::LABELS[$data['type']]);

        return DB::transaction(function () use ($data, $by, $request, $ticket, $customer, $location, $contact, $title, $place) {
            $order = WorkOrder::create($place + $location + $contact + [
                'type' => $data['type'], 'title' => mb_substr($title, 0, 200), 'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'is_urgent' => (bool) ($data['is_urgent'] ?? false), 'status' => 'open', 'connection_request_id' => $request?->id, 'ticket_id' => $ticket?->id,
                'customer_id' => $customer?->id, 'scheduled_at' => $data['scheduled_at'] ?? null, 'created_by' => $by->id,
            ]);
            $order->update(['number' => 'WO'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)]);
            self::event($order, 'created', $by, null, $order->type);
            if (! empty($data['assigned_to'])) {
                $this->assign($order, User::find($data['assigned_to']) ?? throw ValidationException::withMessages(['assigned_to' => 'ইউজার পাওয়া যায়নি']), $by);
            }

            return $order;
        });
    }

    /** শিরোনাম, বিবরণ, সময়, জরুরি, ঠিকানা/লোকেশন বদল */
    public function update(WorkOrder $order, array $data, User $by): void
    {
        $this->mustBeActive($order);
        $before = $order->scheduled_at;
        $order->fill($data)->save();
        if ($order->wasChanged('scheduled_at')) {
            self::event($order, 'scheduled', $by, $before?->format('d-m-Y h:i A'), $order->scheduled_at?->format('d-m-Y h:i A'));
            if ($order->assignee) {
                Notify::user($order->assignee, 'work_order', "কাজ {$order->number} এর সময় বদলেছে", $this->summary($order), self::link($order, $order->assignee));
            }
            $this->smsVisit($order);
        }
    }

    public function assign(WorkOrder $order, ?User $assignee, User $by): void
    {
        $this->mustBeActive($order);
        if ($assignee && ! $this->canAssign($assignee, $order)) {
            throw ValidationException::withMessages(['assigned_to' => 'এই ইউজারকে এই কাজ দেওয়া যায় না']);
        }
        if ($order->assigned_to == $assignee?->id) {
            return;
        }
        $old = $order->assignee?->name;
        $order->update(['assigned_to' => $assignee?->id]);
        $order->unsetRelation('assignee');
        self::event($order, 'assigned', $by, $old, $assignee?->name);
        if ($assignee) {
            Notify::user($assignee, 'work_order', "নতুন কাজ {$order->number}: ".$order->title, $this->summary($order), self::link($order, $assignee));
            $this->smsVisit($order);
        }
    }

    /** কাজের জায়গায় পৌঁছানো; GPS না পেলেও চলে, তবে চিহ্নিত থাকে */
    public function checkIn(WorkOrder $order, ?float $lat, ?float $lng, ?int $accuracy, User $by): void
    {
        if ($order->status !== 'open') {
            throw new ConflictHttpException('এই কাজে আগেই check-in হয়েছে বা কাজটি আর খোলা নেই');
        }
        $distance = $lat !== null && $lng !== null && $order->lat !== null && $order->lng !== null
            ? Location::meters($lat, $lng, $order->lat, $order->lng) : null;
        DB::transaction(function () use ($order, $lat, $lng, $accuracy, $distance, $by) {
            $order->update(['status' => 'in_progress', 'checkin_at' => now(), 'checkin_lat' => $lat, 'checkin_lng' => $lng,
                'checkin_accuracy' => $accuracy, 'checkin_distance' => $distance]);
            self::event($order, 'checkin', $by, null, $lat === null ? 'no_gps' : ($distance === null ? 'gps' : (string) $distance));
        });
        if ($order->ticket && $order->ticket->status === 'open') {
            $this->tickets->changeStatus($order->ticket, 'in_progress', $by, "ওয়ার্ক অর্ডার {$order->number} এর কাজ শুরু");
        }
    }

    /** গিয়ে কাজ করা যায়নি (কেউ বাসায় নেই ইত্যাদি): আবার খোলা, অফিস নতুন সময় দেবে */
    public function visitFailed(WorkOrder $order, string $reason, User $by): void
    {
        $this->mustBeActive($order);
        DB::transaction(function () use ($order, $reason, $by) {
            $order->update(['status' => 'open', 'failed_visits' => $order->failed_visits + 1, 'scheduled_at' => null,
                'checkin_at' => null, 'checkin_lat' => null, 'checkin_lng' => null, 'checkin_accuracy' => null, 'checkin_distance' => null]);
            self::event($order, 'failed', $by, null, null, $reason);
        });
        $this->tellOffice($order, "কাজ {$order->number} করা যায়নি", $reason);
    }

    /** @param UploadedFile[] $files */
    public function addPhotos(WorkOrder $order, array $files, User $by): void
    {
        $this->mustBeActive($order);
        if ($order->photos()->count() + count($files) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['files' => 'এক কাজে সর্বোচ্চ '.self::MAX_PHOTOS.'টা ছবি রাখা যায়']);
        }
        foreach ($files as $file) {
            $path = "work-orders/{$order->id}/".Str::uuid().'.bin';
            Storage::disk('local')->put($path, Crypt::encryptString($file->get()));
            $order->photos()->create(['name' => mb_substr($file->getClientOriginalName() ?: 'photo.jpg', 0, 200), 'path' => $path,
                'mime' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize(), 'uploaded_by' => $by->id]);
        }
        self::event($order, 'photo', $by, null, (string) count($files));
    }

    public function note(WorkOrder $order, string $note, User $by): void
    {
        self::event($order, 'note', $by, null, null, $note);
        if ($by->id !== $order->assigned_to && $order->assignee) {
            Notify::user($order->assignee, 'work_order', "কাজ {$order->number} এ নোট", $note, self::link($order, $order->assignee));
        } elseif ($by->id === $order->assigned_to) {
            $this->tellOffice($order, "কাজ {$order->number} এ নোট", $note);
        }
    }

    /** required = OTP লাগবে, off = এই কাজে বা সেটিংসে নেই, no_sms = SMS চালু নেই বলে নেওয়া যাচ্ছে না, verified */
    public function otpState(WorkOrder $order): string
    {
        return match (true) {
            $order->otp_verified_at !== null => 'verified',
            ! FieldSettings::get('otp') || ! in_array($order->type, WorkOrder::OTP_TYPES, true) || ! SmsService::normalize($order->contact_mobile) => 'off',
            ! SmsSettings::live() => 'no_sms',
            default => 'required',
        };
    }

    public function sendOtp(WorkOrder $order, ?string $ip): void
    {
        $this->mustBeActive($order);
        if ($this->otpState($order) !== 'required') {
            throw new ConflictHttpException('এই কাজে এখন OTP লাগবে না');
        }
        $this->otp->send($order->contact_mobile, "work{$order->id}", null, $ip);
    }

    /**
     * কাজ শেষ। মাঠের স্টাফকে আগে check-in করতে হয়; OTP লাগলে কোড বা না নেওয়ার কারণ দিতে হয়। অফিস থেকে শেষ করলে এগুলো লাগে না।
     *
     * @param  array<string, mixed>  $data  note, otp, otp_skip, feasible, cable_m, point, signal
     */
    public function complete(WorkOrder $order, array $data, User $by, bool $office): void
    {
        $this->mustBeActive($order);
        if (! $office && $order->status !== 'in_progress') {
            throw new ConflictHttpException('আগে কাজের জায়গায় গিয়ে "পৌঁছেছি" চাপুন');
        }
        if ($order->type === 'survey' && ! isset($data['feasible'])) {
            throw ValidationException::withMessages(['feasible' => 'লাইন দেওয়া সম্ভব কি না বলুন']);
        }
        if (! $office && FieldSettings::get('photo_required') && ! $order->photos()->exists()) {
            throw ValidationException::withMessages(['files' => 'অন্তত একটা ছবি দিন']);
        }
        $verified = $order->otp_verified_at;
        $skip = null;
        $state = $this->otpState($order);
        if ($state === 'required') {
            if (! empty($data['otp'])) {
                if (! $this->otp->verify($order->contact_mobile, "work{$order->id}", $data['otp'])) {
                    throw ValidationException::withMessages(['otp' => 'কোড ভুল বা সময় শেষ']);
                }
                $verified = now();
            } else {
                $skip = $office ? 'অফিস থেকে শেষ করা' : (trim((string) ($data['otp_skip'] ?? '')) ?: null);
                if (! $skip) {
                    throw ValidationException::withMessages(['otp' => 'কাস্টমারের মোবাইলে যাওয়া কোড দিন, না পেলে কারণ লিখুন']);
                }
            }
        } elseif ($state === 'no_sms') {
            $skip = 'SMS চালু নেই';
        }
        $result = array_filter(array_intersect_key($data, array_flip(['feasible', 'cable_m', 'point', 'signal'])), fn ($v) => $v !== null && $v !== '');

        DB::transaction(function () use ($order, $data, $by, $verified, $skip, $result) {
            $order->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => $by->id, 'completion_note' => trim($data['note']),
                'otp_verified_at' => $verified, 'otp_skip' => $skip ? mb_substr($skip, 0, 200) : null, 'result' => $result ?: null]);
            self::event($order, 'status', $by, 'in_progress', 'completed', $data['note']);
            if ($request = $order->request) {
                app(RequestService::class)->orderCompleted($request, $order, $by);
            }
            app(ServiceRequestService::class)->orderCompleted($order, $by);
            $this->saveLocation($order);
            if ($order->ticket && $order->ticket->isActive()) {
                $note = "ওয়ার্ক অর্ডার {$order->number}: ".trim($data['note']);
                FieldSettings::get('resolve_ticket') ? $this->tickets->changeStatus($order->ticket, 'resolved', $by, $note) : $this->tickets->comment($order->ticket, $note, true, [], $by);
            }
        });
        $this->tellOffice($order, "কাজ {$order->number} শেষ হয়েছে", $data['note']);
    }

    public function cancel(WorkOrder $order, string $reason, User $by): void
    {
        $this->mustBeActive($order);
        DB::transaction(function () use ($order, $reason, $by) {
            $from = $order->status;
            $order->update(['status' => 'cancelled']);
            self::event($order, 'status', $by, $from, 'cancelled', $reason);
        });
        if ($order->assignee) {
            Notify::user($order->assignee, 'work_order', "কাজ {$order->number} বাতিল", $reason, self::link($order, $order->assignee));
        }
    }

    /** শেষ বা বাতিল কাজ আবার খোলা (কাজ ঠিক হয়নি ইত্যাদি) */
    public function reopen(WorkOrder $order, string $reason, User $by): void
    {
        if ($order->isActive()) {
            throw new ConflictHttpException('কাজটি খোলাই আছে');
        }
        if ($order->request && ! $order->request->isActive()) {
            throw new ConflictHttpException('এই আবেদনের কাজ শেষ হয়ে গেছে। নতুন মেরামতের কাজ খুলুন।');
        }
        DB::transaction(function () use ($order, $reason, $by) {
            $from = $order->status;
            $order->update(['status' => 'open', 'completed_at' => null, 'completed_by' => null, 'completion_note' => null, 'result' => null, 'scheduled_at' => null,
                'otp_verified_at' => null, 'otp_skip' => null, 'checkin_at' => null, 'checkin_lat' => null, 'checkin_lng' => null, 'checkin_accuracy' => null, 'checkin_distance' => null]);
            self::event($order, 'status', $by, $from, 'open', $reason);
        });
        if ($order->assignee) {
            Notify::user($order->assignee, 'work_order', "কাজ {$order->number} আবার খোলা হয়েছে", $reason, self::link($order, $order->assignee));
        }
    }

    public function canAssign(User $user, WorkOrder $order): bool
    {
        if (! $user->isActive() || ! $user->seesBranch($order->branch_id) && $order->branch_id !== null) {
            return false;
        }

        return $user->panel() === Panel::STAFF || ($user->panel() === Panel::STUDIO && $user->can('field.view'));
    }

    /** কাকে কাজ দেওয়া যায় + কার হাতে এখন কয়টা কাজ */
    public function assignees(User $actor): Collection
    {
        $load = WorkOrder::withoutGlobalScopes()->whereIn('status', WorkOrder::ACTIVE)->whereNotNull('assigned_to')
            ->selectRaw('assigned_to, COUNT(*) AS n')->groupBy('assigned_to')->pluck('n', 'assigned_to');

        return User::with(['roles.permissions', 'permissions'])->where('status', 'active')
            ->when($actor->branch_id, fn ($q, $branch) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch)))
            ->orderBy('name')->get()
            ->filter(fn (User $u) => $u->panel() === Panel::STAFF || ($u->panel() === Panel::STUDIO && $u->can('field.view')))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'panel' => $u->panel(), 'branch_id' => $u->branch_id,
                'role' => Panel::ROLE_LABELS[$u->roles->first()?->name] ?? null, 'open' => (int) ($load[$u->id] ?? 0)])->values();
    }

    public static function link(WorkOrder $order, User $user): string
    {
        return $user->panel() === Panel::STAFF ? "/staff/work-orders/{$order->id}" : "/studio/support/work-orders?id={$order->id}";
    }

    public static function event(WorkOrder|ConnectionRequest|ServiceRequest $subject, string $type, ?User $by, ?string $old = null, ?string $new = null, ?string $note = null): void
    {
        $kind = match (true) {
            $subject instanceof WorkOrder => 'order',
            $subject instanceof ServiceRequest => 'service',
            default => 'request',
        };
        FieldEvent::create(['subject_type' => $kind, 'subject_id' => $subject->id, 'type' => $type, 'user_id' => $by?->id,
            'old_value' => $old === null ? null : mb_substr($old, 0, 150), 'new_value' => $new === null ? null : mb_substr($new, 0, 150),
            'note' => ($note = trim((string) $note)) === '' ? null : mb_substr($note, 0, 1000)]);
    }

    private function mustBeActive(WorkOrder $order): void
    {
        if (! $order->isActive()) {
            throw new ConflictHttpException('কাজটি আগেই শেষ বা বাতিল');
        }
    }

    /** কাস্টমারের ম্যাপের জায়গা জানা না থাকলে check-in এর জায়গা (শুধু ভালো GPS হলে) */
    private function saveLocation(WorkOrder $order): void
    {
        if ($order->checkin_lat === null || $order->checkin_lng === null || $order->type === 'survey' || ($order->checkin_accuracy ?? 999) > 50) {
            return;
        }
        $customer = Customer::withoutGlobalScopes()->find($order->customer_id);
        if ($customer && $customer->lat === null) {
            $customer->update(['lat' => $order->checkin_lat, 'lng' => $order->checkin_lng]);
        }
    }

    private function summary(WorkOrder $order): string
    {
        return implode(' · ', array_filter([$order->contact_name, $order->address, $order->scheduled_at?->format('d-m-Y h:i A')]));
    }

    private function tellOffice(WorkOrder $order, string $title, ?string $body): void
    {
        if ($creator = $order->creator) {
            Notify::user($creator, 'work_order', $title, $body, self::link($order, $creator));
        }
    }

    /** টেকনিশিয়ান কবে যাবে (টেমপ্লেট চালু থাকলে); সময় ও লোক দুটোই ঠিক হলে */
    private function smsVisit(WorkOrder $order): void
    {
        if (! $order->scheduled_at || ! $order->assigned_to || ! $order->scheduled_at->isFuture() || ! $order->contact_mobile) {
            return;
        }
        try {
            if ($template = SmsService::template('visit_scheduled')) {
                $order->load('assignee');
                app(SmsService::class)->send($order->contact_mobile, SmsService::fill($template->body, [
                    'name' => $order->contact_name, 'date' => Carbon::parse($order->scheduled_at)->format('d-m-Y h:i A'), 'staff' => $order->assignee?->name,
                    'work' => WorkOrder::LABELS[$order->type],
                ]), ['customer_id' => $order->customer_id, 'template_key' => 'visit_scheduled']);
            }
        } catch (Throwable $e) {
            Log::warning('কাজের সময়ের SMS যায়নি: '.$e->getMessage());
        }
    }
}
