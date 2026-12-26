<?php

namespace App\Modules\Core\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\TrashItem;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Holiday;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Network\Models\IpPool;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterSync;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Package\Models\Package;
use App\Modules\Portal\Models\MediaServer;
use App\Modules\Portal\Models\PortalNotice;
use App\Modules\Support\Models\TicketCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * রিসাইকেল বিন: Studio থেকে কিছু মুছলে তার আগের অবস্থা এখানে থাকে, DAYS দিন পর্যন্ত ফেরত আনা যায়।
 * লগিন ছাড়া মোছা (কমান্ড, queue) এখানে আসে না। টাকার হিসাব (বিল, পেমেন্ট, ভাউচার) মোছাই যায় না, তাই এখানে নেই।
 */
class Trash
{
    public const DAYS = 90;

    /** ধরন => [মডেল, দেখা ও ফেরত আনার অনুমতি, নামের কলাম] */
    public const TYPES = [
        'customer' => [Customer::class, 'customers.manage', 'name'],
        'service' => [CustomerService::class, 'customers.manage', 'username'],
        'package' => [Package::class, 'packages.manage', 'name'],
        'user' => [User::class, 'users.manage', 'name'],
        'employee' => [Employee::class, 'hrm.manage', 'name'],
        'holiday' => [Holiday::class, 'hrm.manage', 'name'],
        'product' => [Product::class, 'inventory.manage', 'name'],
        'product_category' => [ProductCategory::class, 'inventory.manage', 'name'],
        'branch' => [Branch::class, 'branches.manage', 'name'],
        'zone' => [Zone::class, 'branches.manage', 'name'],
        'area' => [Area::class, 'branches.manage', 'name'],
        'router' => [Router::class, 'network.manage', 'name'],
        'device' => [NetworkDevice::class, 'network.manage', 'name'],
        'ip_pool' => [IpPool::class, 'network.manage', 'name'],
        'map_node' => [MapNode::class, 'gis.manage', 'name'],
        'cable' => [FiberCable::class, 'gis.manage', 'name'],
        'account' => [Account::class, 'accounts.manage', 'name'],
        'cms_page' => [CmsPage::class, 'cms.manage', 'title'],
        'cms_banner' => [CmsBanner::class, 'cms.manage', 'title'],
        'cms_faq' => [CmsFaq::class, 'cms.manage', 'question'],
        'portal_notice' => [PortalNotice::class, 'portal.manage', 'title'],
        'media_server' => [MediaServer::class, 'portal.manage', 'name'],
        'sms_template' => [SmsTemplate::class, 'settings.manage', 'name'],
        'ticket_category' => [TicketCategory::class, 'settings.manage', 'name'],
    ];

    /** মোছার সময় এই unique কলামগুলো খালি বা বদলে যায়, তাই ফেরত আনলে আগের মান বসে। true = অন্য কেউ নিয়ে নিলে খালি থাকে */
    private const FREED = [
        Customer::class => ['code' => false],
        CustomerService::class => ['username' => true],
        User::class => ['mobile' => false, 'email' => false],
        Employee::class => ['code' => true, 'user_id' => true, 'device_user_id' => true],
    ];

    /** ফেরত আনার আগে যেটা থাকতে হবে: কলাম => [মডেল, নাম] */
    private const NEEDS = [
        CustomerService::class => ['customer_id' => [Customer::class, 'কাস্টমার'], 'package_id' => [Package::class, 'প্যাকেজ']],
        FiberCable::class => ['from_node_id' => [MapNode::class, 'ম্যাপের জায়গা'], 'to_node_id' => [MapNode::class, 'ম্যাপের জায়গা']],
    ];

    /** put() করা, `deleted` ইভেন্টে আবার লেখা লাগবে না @var array<string, true> */
    private static array $taken = [];

    /** AppServiceProvider থেকে একবার: মোছা সফল হলেই বিনে যায় */
    public static function listen(): void
    {
        foreach (self::TYPES as [$model]) {
            $model::deleted(function (Model $row) {
                $key = self::key($row);
                if (isset(self::$taken[$key])) {
                    unset(self::$taken[$key]);
                } else {
                    self::save($row, []);
                }
            });
        }
    }

    /**
     * মোছার আগে মান বদলালে (FREED) বা সাথে অন্য কিছু মুছলে কন্ট্রোলার সেই transaction এর শুরুতে নিজে ডাকে।
     *
     * @param  list<Model>  $with  সাথে মোছা জিনিস (কাস্টমারের কানেকশন, রিসেলার ইউজারের রিসেলার)
     */
    public static function put(Model $row, array $with = []): void
    {
        foreach ([$row, ...$with] as $m) {
            if (self::type($m)) {
                self::$taken[self::key($m)] = true;
            }
        }
        self::save($row, $with);
    }

    private static function key(Model $row): string
    {
        return $row::class.':'.$row->getKey();
    }

    /** @param list<Model> $with */
    private static function save(Model $row, array $with): void
    {
        $type = self::type($row);
        if (! $type || ! Auth::guard('web')->hasUser()) {
            return;
        }
        $label = (string) ($row->getAttribute(self::TYPES[$type][2]) ?: $row->getAttribute('code') ?: '#'.$row->getKey());
        if ($row instanceof CustomerService) {
            $label = trim(($row->customer?->name ?? '').' · '.($row->username ?: $row->package?->name), ' ·');
        } elseif ($row instanceof Customer) {
            $label .= " ({$row->code})";
        }
        TrashItem::updateOrCreate(['type' => $type, 'model_id' => $row->getKey()], [
            'label' => mb_substr($label, 0, 200),
            'branch_id' => self::branch($row),
            'data' => array_map(fn (Model $m) => ['model' => $m::class, 'attributes' => $m->getRawOriginal()], [$row, ...$with]),
            'deleted_by' => Auth::guard('web')->id(),
            'created_at' => now(),
        ]);
    }

    private static function type(Model $row): ?string
    {
        foreach (self::TYPES as $type => [$model]) {
            if ($row::class === $model) {
                return $type;
            }
        }

        return null;
    }

    private static function branch(Model $row): ?int
    {
        return match (true) {
            $row instanceof CustomerService => $row->customer?->branch_id,
            $row instanceof Area => $row->zone?->branch_id,
            $row instanceof Branch => null,
            default => $row->getAttribute('branch_id'),
        };
    }

    /** @return string ইউজারকে দেখানোর বার্তা */
    public static function restore(TrashItem $item): string
    {
        $notes = [];
        try {
            DB::transaction(function () use ($item, &$notes) {
                foreach ($item->data as $i => $part) {
                    $row = self::bring($part['model'], $part['attributes'], $notes);
                    if ($i === 0) {
                        AuditLogger::log('restored', $row, [], ['name' => $item->label]);
                    }
                }
                $item->delete();
            });
        } catch (QueryException $e) {
            throw new ConflictHttpException(($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'UNIQUE')
                ? 'একই নাম বা নম্বরের আরেকটা এখন চালু আছে, তাই ফেরত আনা যায়নি'
                : 'এটা যার অধীনে ছিল সেটা আর নেই। আগে সেটা ফেরত আনুন।');
        }
        $notes[] = match ($item->type) {
            'router' => 'কাস্টমারদের এই রাউটারে আবার বেছে দিতে হবে',
            'device' => 'পোর্ট ও ONU এর তালিকা পরের পোলিংয়ে আসবে',
            default => null,
        };

        return implode('। ', array_filter(['ফেরত আনা হয়েছে', ...$notes]));
    }

    private static function bring(string $model, array $attributes, array &$notes): Model
    {
        $id = $attributes['id'];
        foreach (self::NEEDS[$model] ?? [] as $column => [$parent, $name]) {
            if (! $parent::withoutGlobalScopes()->whereNull('deleted_at')->whereKey($attributes[$column])->exists()) {
                throw new ConflictHttpException("এর {$name} মোছা আছে, আগে সেটা ফেরত আনুন");
            }
        }
        if (! in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            DB::table((new $model)->getTable())->insert($attributes);

            return $model::withoutGlobalScopes()->findOrFail($id);
        }

        $row = $model::withoutGlobalScopes()->whereNotNull('deleted_at')->find($id)
            ?? throw new ConflictHttpException('এটা আর ডাটাবেসে নেই, তাই ফেরত আনা যাবে না');
        if ($model === Package::class && Package::where('name', $row->name)->exists()) {
            throw new ConflictHttpException("\"{$row->name}\" নামে আরেকটা প্যাকেজ চালু আছে");
        }
        foreach (self::FREED[$model] ?? [] as $column => $optional) {
            $value = $attributes[$column] ?? null;
            $free = $value === null || ! $model::withoutGlobalScopes()->whereKeyNot($id)->where($column, $value)->exists();
            if ($free && $column === 'user_id' && $value !== null) {
                $free = User::whereKey($value)->exists();
            }
            if (! $free && ! $optional) {
                throw new ConflictHttpException("{$value} এখন অন্য কারও নামে আছে, তাই ফেরত আনা যায়নি");
            }
            if (! $free) {
                $notes[] = $column === 'username' ? "{$value} ইউজারনেমটা এখন অন্য লাইনে, তাই ফাঁকা আছে" : null;
            }
            $row->setAttribute($column, $free ? $value : null);
        }
        if ($row instanceof CustomerService) {
            if ($row->ip_address && CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('ip_address', $row->ip_address)->exists()) {
                $notes[] = "{$row->ip_address} এখন অন্য লাইনে, তাই IP ফাঁকা আছে";
                $row->ip_address = null;
            }
            if ($row->router_id) {
                $row->sync_status = 'pending'; // restore() এর পর RouterSync রাউটারে পাঠায়
            }
        }
        $row->restore(); // একই সাথে উপরের মানগুলোও বসে
        if ($row instanceof CustomerService) {
            RouterSync::trackIp($row);
            app(BillingService::class)->syncCustomerStatus($row->customer()->withoutGlobalScopes()->first());
        }

        return $row;
    }

    /** বিন থেকে একেবারে বাদ: ওয়েবসাইটের বা কর্মচারীর ছবি থাকলে সেটাও */
    public static function forget(TrashItem $item): void
    {
        $first = $item->data[0]['attributes'];
        $image = $first['image'] ?? null;
        $item->delete();
        if ($item->type === 'employee' && ($photo = $first['photo'] ?? null)) {
            Storage::disk('local')->delete("hrm/photos/{$photo}");
        }
        if ($image && str_starts_with($item->type, 'cms_')) {
            Storage::disk('local')->delete("cms/{$image}");
        }
    }

    public static function prune(): int
    {
        $old = TrashItem::where('created_at', '<', now()->subDays(self::DAYS))->get();
        $old->each(fn (TrashItem $item) => self::forget($item));

        return $old->count();
    }

    /** ইউজারের যেসব ধরন দেখার অনুমতি আছে @return list<string> */
    public static function typesFor(User $user): array
    {
        return array_keys(array_filter(self::TYPES, fn ($t) => $user->can($t[1])));
    }
}
