<?php

namespace App\Modules\Field\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Location;
use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Notification\Services\Notify;
use App\Modules\Notification\Services\SmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/** নতুন কানেকশনের আবেদন: নতুন → সার্ভে → অনুমোদন (কাস্টমার তৈরি) → ইনস্টল → চালু; যেকোনো ধাপে বাতিল */
final class RequestService
{
    public function __construct(private WorkOrderService $orders, private CustomerRegistrar $registrar) {}

    public function create(array $data, string $source, ?User $by, ?string $ip = null): ConnectionRequest
    {
        $location = Location::resolve($data, $by);
        $request = DB::transaction(function () use ($data, $source, $by, $ip, $location) {
            $request = ConnectionRequest::create($location + array_intersect_key($data, array_flip(['name', 'mobile', 'alt_mobile', 'address', 'lat', 'lng', 'package_id', 'note']))
                + ['source' => $source, 'status' => 'new', 'created_by' => $by?->id, 'ip' => $ip]);
            $request->update(['number' => 'CR'.str_pad((string) $request->id, 6, '0', STR_PAD_LEFT)]);
            WorkOrderService::event($request, 'created', $by, null, $source);

            return $request;
        });
        $this->announce($request);

        return $request;
    }

    /** সার্ভে, বা অনুমোদনের পর লাইন বসানোর কাজ খোলা */
    public function schedule(ConnectionRequest $request, string $type, array $data, User $by): WorkOrder
    {
        $this->mustBeActive($request);
        if ($type === 'installation' && ! $request->customer_id) {
            throw new ConflictHttpException('আগে আবেদন অনুমোদন করুন, তখন কাস্টমার তৈরি হবে');
        }
        if ($type === 'survey' && ! in_array($request->status, ['new', 'survey'], true)) {
            throw new ConflictHttpException('আবেদন অনুমোদনের পর আর সার্ভে লাগে না');
        }
        if ($request->orders()->withoutGlobalScopes()->where('type', $type)->whereIn('status', WorkOrder::ACTIVE)->exists()) {
            throw new ConflictHttpException('এই কাজ আগেই খোলা আছে');
        }

        return DB::transaction(function () use ($request, $type, $data, $by) {
            $order = $this->orders->create(['type' => $type] + $data, $by, $request);
            $this->move($request, $type === 'survey' ? 'survey' : 'installing', $by);

            return $order;
        });
    }

    /** অনুমোদন: আগের কাস্টমারের সাথে জোড়া, না হলে নতুন কাস্টমার (অবস্থা "অপেক্ষমাণ") */
    public function approve(ConnectionRequest $request, array $data, User $by): Customer
    {
        if (! in_array($request->status, ['new', 'survey'], true)) {
            throw new ConflictHttpException('আবেদনটি আগেই অনুমোদিত বা বন্ধ');
        }

        return DB::transaction(function () use ($request, $data, $by) {
            if (! empty($data['customer_id'])) {
                $customer = Customer::findOrFail($data['customer_id']);
            } else {
                $location = Location::resolve($data, $by);
                if (! $location['branch_id']) {
                    throw ValidationException::withMessages(['branch_id' => 'কোন ব্রাঞ্চের কাস্টমার তা বাছুন']);
                }
                $customer = $this->registrar->create($location + $request->only(['name', 'mobile', 'alt_mobile', 'address', 'lat', 'lng'])
                    + ['connection_date' => today(), 'notes' => "আবেদন {$request->number}"])->refresh();
            }
            $request->update(['customer_id' => $customer->id, 'approved_at' => now()] + $customer->only(['branch_id', 'zone_id', 'area_id']));
            $this->move($request, 'approved', $by, $data['note'] ?? null);
            // সার্ভে চলাকালেই অনুমোদন হলে সেই কাজ আর লাগে না
            foreach ($request->orders()->withoutGlobalScopes()->where('type', 'survey')->whereIn('status', WorkOrder::ACTIVE)->get() as $order) {
                $this->orders->cancel($order, 'আবেদন অনুমোদন হয়ে গেছে', $by);
            }

            return $customer;
        });
    }

    public function reject(ConnectionRequest $request, string $reason, User $by): void
    {
        $this->mustBeActive($request);
        DB::transaction(function () use ($request, $reason, $by) {
            foreach ($request->orders()->withoutGlobalScopes()->whereIn('status', WorkOrder::ACTIVE)->get() as $order) {
                $this->orders->cancel($order, 'আবেদন বাতিল: '.$reason, $by);
            }
            $request->update(['reject_reason' => $reason, 'closed_at' => now()]);
            $this->move($request, 'rejected', $by, $reason);
        });
    }

    /** বাতিল আবেদন আবার চালু, বা কাজ ছাড়াই "চালু হয়েছে" */
    public function reopen(ConnectionRequest $request, User $by): void
    {
        if ($request->status !== 'rejected') {
            throw new ConflictHttpException('শুধু বাতিল আবেদন আবার চালু করা যায়');
        }
        $request->update(['reject_reason' => null, 'closed_at' => null]);
        $this->move($request, $request->customer_id ? 'approved' : ($request->survey ? 'survey' : 'new'), $by);
    }

    public function finish(ConnectionRequest $request, ?User $by): void
    {
        $this->mustBeActive($request);
        if (! $request->customer_id) {
            throw new ConflictHttpException('আগে আবেদন অনুমোদন করুন');
        }
        DB::transaction(function () use ($request, $by) {
            foreach ($request->orders()->withoutGlobalScopes()->whereIn('status', WorkOrder::ACTIVE)->get() as $order) {
                $this->orders->cancel($order, 'আবেদন অফিস থেকে শেষ করা হয়েছে', $by);
            }
            $request->update(['closed_at' => now()]);
            $this->move($request, 'completed', $by);
        });
    }

    /** ওয়ার্ক অর্ডার শেষ হলে: সার্ভের ফল লেখা, বা লাইন বসলে আবেদন শেষ */
    public function orderCompleted(ConnectionRequest $request, WorkOrder $order, User $by): void
    {
        if (! $request->isActive()) {
            return;
        }
        if ($order->type === 'survey') {
            $request->update(['survey' => ($order->result ?? []) + ['note' => $order->completion_note, 'by' => $by->name, 'at' => now()->toIso8601String()]]
                + ($request->lat === null && $order->checkin_lat !== null ? ['lat' => $order->checkin_lat, 'lng' => $order->checkin_lng] : []));
            WorkOrderService::event($request, 'surveyed', $by, null, ($order->result['feasible'] ?? false) ? 'yes' : 'no', $order->completion_note);
        } elseif ($order->type === 'installation') {
            $request->update(['closed_at' => now()]);
            $this->move($request, 'completed', $by, $order->number);
        }
    }

    private function move(ConnectionRequest $request, string $to, ?User $by, ?string $note = null): void
    {
        if ($request->status === $to) {
            return;
        }
        $from = $request->status;
        $request->update(['status' => $to]);
        WorkOrderService::event($request, 'status', $by, $from, $to, $note);
    }

    private function mustBeActive(ConnectionRequest $request): void
    {
        if (! $request->isActive()) {
            throw new ConflictHttpException('আবেদনটি আগেই শেষ বা বাতিল');
        }
    }

    /** অফিসের যাদের দেখার কথা তাদের বেল, আর আবেদনকারীকে SMS (টেমপ্লেট চালু থাকলে) */
    private function announce(ConnectionRequest $request): void
    {
        try {
            $users = User::with(['roles.permissions', 'permissions'])->where('status', 'active')->get()
                ->filter(fn (User $u) => $u->panel() === Panel::STUDIO && $u->can('field.manage') && $u->seesBranch($request->branch_id)
                    && $u->allowsLocation($request->zone_id, $request->area_id));
            Notify::users($users, 'connection_request', "নতুন কানেকশনের আবেদন {$request->number}", "{$request->name}, {$request->mobile}, {$request->address}",
                "/studio/connection-requests?id={$request->id}");
            if ($template = SmsService::template('request_received')) {
                app(SmsService::class)->send($request->mobile, SmsService::fill($template->body, ['name' => $request->name, 'request' => $request->number]), ['template_key' => 'request_received']);
            }
        } catch (Throwable $e) {
            Log::warning('আবেদনের খবর পাঠানো যায়নি: '.$e->getMessage());
        }
    }
}
