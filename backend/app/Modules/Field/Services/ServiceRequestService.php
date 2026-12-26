<?php

namespace App\Modules\Field\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Notification\Services\Notify;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/** কাস্টমারের অনুরোধ (পোর্টাল): প্যাকেজ বদল ও লাইন সরানো। এক লাইনে একসাথে প্রতিটা একটাই চলে */
final class ServiceRequestService
{
    private const CHARGE_DUE_DAYS = 7;

    public function __construct(private WorkOrderService $orders, private BillingService $billing) {}

    /** কাস্টমার যেগুলোতে যেতে পারে: একই ধরনের কানেকশনের, ওয়েবসাইটে দেখানো মাসিক প্যাকেজ */
    public static function packages(array $types): Builder
    {
        return Package::where('status', 'active')->where('is_public', true)->where('validity_unit', '!=', 'hour')->whereIn('connection_type', $types ?: ['-']);
    }

    // ---- কাস্টমার ----

    public function changePackage(Customer $customer, int $serviceId, int $packageId, ?string $note, ?string $ip): ServiceRequest
    {
        $service = $this->line($customer, $serviceId);
        $package = self::packages([$service->connection_type])->find($packageId);
        if (! $package) {
            throw ValidationException::withMessages(['package_id' => 'এই প্যাকেজ এই কানেকশনে নেওয়া যায় না']);
        }
        if ($package->id === $service->package_id) {
            throw ValidationException::withMessages(['package_id' => 'এটাই আপনার এখনকার প্যাকেজ']);
        }

        return $this->open($customer, $service, 'package', ['from_package_id' => $service->package_id, 'to_package_id' => $package->id,
            'old_fee' => self::net($service->fee(), $service), 'new_fee' => self::net($package->price, $service), 'note' => $note, 'ip' => $ip]);
    }

    /** @param array<string, mixed> $data address, zone_id, area_id, lat, lng, preferred_date, note */
    public function transfer(Customer $customer, int $serviceId, array $data, ?string $ip): ServiceRequest
    {
        $service = $this->line($customer, $serviceId);

        return $this->open($customer, $service, 'transfer', self::place($customer, $data) + ['old_address' => $customer->address, 'new_address' => $data['address'],
            'lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null, 'preferred_date' => $data['preferred_date'] ?? null, 'note' => $data['note'] ?? null, 'ip' => $ip]);
    }

    /** অফিস দেখার আগে কাস্টমার নিজে তুলে নিতে পারে */
    public function withdraw(ServiceRequest $request): void
    {
        $this->locked($request, 'pending', function (ServiceRequest $request) {
            $this->move($request, 'cancelled', null);
        });
    }

    // ---- অফিস ----

    /** @param array<string, mixed> $data প্যাকেজ: monthly_fee; ট্রান্সফার: charge, zone_id, area_id, assigned_to, scheduled_at, description; দুটোতেই reply */
    public function approve(ServiceRequest $request, array $data, User $by): void
    {
        $this->locked($request, 'pending', function (ServiceRequest $request) use ($data, $by) {
            $service = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->lockForUpdate()->find($request->customer_service_id);
            if (! $service || $request->customer->trashed() || $request->customer->status === 'left') {
                throw new ConflictHttpException('এই কানেকশন আর নেই। অনুরোধটি বাতিল করুন।');
            }
            $request->fill(['reply' => $data['reply'] ?? null, 'decided_by' => $by->id, 'decided_at' => now()]);
            $request->type === 'package' ? $this->applyPackage($request, $service, $data, $by) : $this->applyTransfer($request, $data, $by);
        });
    }

    /** পরের বিল থেকে নতুন দাম; এই মেয়াদের বিল বদলায় না। রাউটারে নতুন গতি সাথে সাথে যায় */
    private function applyPackage(ServiceRequest $request, CustomerService $service, array $data, User $by): void
    {
        $package = $request->toPackage;
        if (! $package || $package->trashed() || $package->connection_type !== $service->connection_type) {
            throw new ConflictHttpException('এই প্যাকেজ আর নেই। অনুরোধটি বাতিল করুন।');
        }
        $special = $data['monthly_fee'] ?? null; // ফাঁকা = প্যাকেজের দাম
        $fee = (float) ($special ?? $package->price);
        $service->update(['package_id' => $package->id, 'monthly_fee' => $special, 'discount' => min($service->discount, $fee)]);
        $request->new_fee = self::net($fee, $service);
        $this->move($request, 'completed', $by);
    }

    private function applyTransfer(ServiceRequest $request, array $data, User $by): void
    {
        if (array_key_exists('zone_id', $data) || array_key_exists('area_id', $data)) {
            $request->fill(self::place($request->customer, $data));
        }
        $request->charge = round((float) ($data['charge'] ?? 0), 2);
        if ($request->charge > 0) {
            $request->invoice_id = $this->billing->manualInvoice($request->customer, [["লাইন সরানোর চার্জ ({$request->number})", $request->charge, 'other']],
                today()->addDays(self::CHARGE_DUE_DAYS))->id;
        }
        $this->move($request, 'approved', $by);
        $this->openOrder($request, $data, $by);
    }

    /** আগের কাজ বাতিল হয়ে থাকলে টেকনিশিয়ানের নতুন কাজ */
    public function reschedule(ServiceRequest $request, array $data, User $by): void
    {
        $this->locked($request, 'approved', function (ServiceRequest $request) use ($data, $by) {
            if ($request->order?->isActive()) {
                throw new ConflictHttpException('এই কাজ আগেই খোলা আছে');
            }
            $this->openOrder($request, $data, $by);
        });
    }

    public function reject(ServiceRequest $request, string $reason, User $by): void
    {
        $this->locked($request, null, function (ServiceRequest $request) use ($reason, $by) {
            if ($request->order?->isActive()) {
                $this->orders->cancel($request->order, 'লাইন সরানোর অনুরোধ বাতিল: '.$reason, $by);
            }
            $invoice = $request->invoice;
            if ($invoice && in_array($invoice->status, Invoice::OPEN, true) && $invoice->paid <= 0) { // টাকা দেওয়া হয়ে থাকলে অফিস ফেরত দেবে
                $this->billing->cancelInvoice($invoice, "অনুরোধ {$request->number} বাতিল");
            }
            $request->fill(['reply' => $reason, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->move($request, 'rejected', $by, $reason);
        });
    }

    /** "লাইন সরানো" কাজ শেষ হলে কাস্টমারের ঠিকানা, এলাকা ও ম্যাপের জায়গা বদলায় */
    public function orderCompleted(WorkOrder $order, User $by): void
    {
        $request = ServiceRequest::withoutGlobalScopes()->where('work_order_id', $order->id)->where('status', 'approved')->lockForUpdate()->first();
        if (! $request) {
            return;
        }
        $gps = $order->checkin_lat !== null && ($order->checkin_accuracy ?? 999) <= 50;
        $customer = $request->customer;
        $customer->update(['address' => $request->new_address,
            // কাস্টমার ম্যাপে না দেখালে টেকনিশিয়ানের GPS; কোনোটাই না থাকলে ফাঁকা, কারণ আগের জায়গাটা এখন ভুল
            'lat' => $request->lat ?? ($gps ? $order->checkin_lat : null), 'lng' => $request->lng ?? ($gps ? $order->checkin_lng : null)]
            + ($request->new_zone_id ? ['zone_id' => $request->new_zone_id, 'area_id' => $request->new_area_id] : []));
        $this->move($request, 'completed', $by, $order->number);
    }

    // ---- ভেতরের ----

    private function open(Customer $customer, CustomerService $service, string $type, array $data): ServiceRequest
    {
        $request = DB::transaction(function () use ($customer, $service, $type, $data) {
            CustomerService::withoutGlobalScopes()->lockForUpdate()->find($service->id); // দুবার চাপলেও একটাই
            if (ServiceRequest::withoutGlobalScopes()->where('customer_service_id', $service->id)->where('type', $type)->whereIn('status', ServiceRequest::ACTIVE)->exists()) {
                throw new ConflictHttpException('এই কানেকশনের একটা অনুরোধ আগেই অপেক্ষায় আছে');
            }
            $request = ServiceRequest::create($customer->only(['branch_id', 'zone_id', 'area_id', 'reseller_id'])
                + ['customer_id' => $customer->id, 'customer_service_id' => $service->id, 'type' => $type, 'status' => 'pending'] + $data);
            $request->update(['number' => 'SR'.str_pad((string) $request->id, 6, '0', STR_PAD_LEFT)]);
            WorkOrderService::event($request, 'created', null, null, 'portal');

            return $request;
        });
        $this->announce($request, $customer);

        return $request;
    }

    private function openOrder(ServiceRequest $request, array $data, User $by): void
    {
        $order = $this->orders->create(['type' => 'shifting', 'customer_id' => $request->customer_id, 'assigned_to' => $data['assigned_to'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? null, 'title' => "লাইন সরানো {$request->number}",
            'description' => trim("আগের ঠিকানা: {$request->old_address}\n".($data['description'] ?? $request->note ?? ''))], $by,
            place: ['address' => $request->new_address, 'lat' => $request->lat, 'lng' => $request->lng]
                + ($request->new_zone_id ? ['zone_id' => $request->new_zone_id, 'area_id' => $request->new_area_id] : []));
        $request->update(['work_order_id' => $order->id]);
        $request->unsetRelation('order');
    }

    private function line(Customer $customer, int $id): CustomerService
    {
        return CustomerService::withoutGlobalScopes()->with('package')->whereNull('deleted_at')->where('customer_id', $customer->id)
            ->whereIn('status', ['active', 'suspended'])->find($id) ?? throw ValidationException::withMessages(['customer_service_id' => 'কানেকশন বাছুন']);
    }

    /** মাসে কত দেবে, এখনকার ছাড় ধরে */
    private static function net(float $fee, CustomerService $service): float
    {
        return round(max(0.0, $fee - $service->discount), 2);
    }

    /** নতুন এলাকা কাস্টমারের নিজের ব্রাঞ্চেরই হতে হবে; না দিলে ঠিকানা পড়ে অফিস বসায় */
    private static function place(Customer $customer, array $data): array
    {
        $area = empty($data['area_id']) ? null : Area::find($data['area_id']);
        $zone = $area ? Zone::find($area->zone_id) : (empty($data['zone_id']) ? null : Zone::find($data['zone_id']));
        if ((! empty($data['area_id']) || ! empty($data['zone_id'])) && $zone?->branch_id !== $customer->branch_id) {
            throw ValidationException::withMessages(['zone_id' => 'এই জোন/এলাকা কাস্টমারের ব্রাঞ্চে নেই']);
        }

        return ['new_zone_id' => $zone?->id, 'new_area_id' => $area?->id];
    }

    /** একই অনুরোধে দুজন একসাথে সিদ্ধান্ত দিলে পরেরজন আটকায়; $status = null মানে যেকোনো চলমান */
    private function locked(ServiceRequest $request, ?string $status, callable $do): void
    {
        DB::transaction(function () use ($request, $status, $do) {
            $fresh = ServiceRequest::withoutGlobalScopes()->lockForUpdate()->findOrFail($request->id);
            if ($status ? $fresh->status !== $status : ! $fresh->isActive()) {
                throw new ConflictHttpException('এই অনুরোধে আগেই সিদ্ধান্ত হয়ে গেছে, পেজটি রিফ্রেশ করুন');
            }
            $do($fresh);
        });
    }

    private function move(ServiceRequest $request, string $to, ?User $by, ?string $note = null): void
    {
        $from = $request->status;
        $request->status = $to;
        if (! $request->isActive()) {
            $request->closed_at = now();
        }
        $request->save();
        WorkOrderService::event($request, 'status', $by, $from, $to, $note);
    }

    private function announce(ServiceRequest $request, Customer $customer): void
    {
        try {
            $users = User::with(['roles.permissions', 'permissions'])->where('status', 'active')->get()
                ->filter(fn (User $u) => $u->panel() === Panel::STUDIO && $u->can('field.view') && $u->can(self::permission($request)) && $u->seesBranch($request->branch_id)
                    && $u->allowsLocation($request->zone_id, $request->area_id));
            $what = $request->type === 'package' ? "প্যাকেজ বদল: {$request->fromPackage?->name} → {$request->toPackage?->name}" : "লাইন সরানো: {$request->new_address}";
            Notify::users($users, 'service_request', "কাস্টমারের অনুরোধ {$request->number}", "{$customer->code} {$customer->name}, {$what}", "/studio/service-requests?id={$request->id}");
        } catch (Throwable $e) {
            Log::warning('অনুরোধের খবর পাঠানো যায়নি: '.$e->getMessage());
        }
    }

    /** কে সিদ্ধান্ত দিতে পারে */
    public static function permission(ServiceRequest $request): string
    {
        return $request->type === 'package' ? 'customers.manage' : 'field.manage';
    }
}
