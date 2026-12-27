<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerDocument;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * কাস্টমারের প্রোফাইল → নোট ও ইতিহাস: কাস্টমার, তার কানেকশন, কাগজ, বিল ও পেমেন্টে কে কখন কী করেছে।
 * অডিট লগের বাছাই করা ঘরগুলোই দেখায় (IP, ব্রাউজার বা গোপন মান নয়); বিল ও পেমেন্ট billing.view থাকলে।
 */
class CustomerActivityController extends Controller
{
    use ApiResponse;

    private const FIELDS = ['name', 'mobile', 'alt_mobile', 'address', 'status', 'kyc_status', 'package_id', 'username', 'ip_address', 'mac_address',
        'monthly_fee', 'discount', 'expiry_at', 'amount', 'method', 'total', 'number', 'type'];

    public function __invoke(Request $request, Customer $customer): JsonResponse
    {
        $money = $request->user()->can('billing.view');
        $of = fn (string $model) => $model::withoutGlobalScopes()->where('customer_id', $customer->id)->select('id');
        $subjects = [CustomerService::class => 'service', CustomerDocument::class => 'document'] + ($money ? [Invoice::class => 'invoice', Payment::class => 'payment'] : []);

        $logs = AuditLog::with('user:id,name')
            ->where('action', 'not like', '%viewed')
            ->where(function ($q) use ($customer, $subjects, $of) {
                $q->where(fn ($w) => $w->where('auditable_type', $customer->getMorphClass())->where('auditable_id', $customer->id));
                foreach (array_keys($subjects) as $model) {
                    $q->orWhere(fn ($w) => $w->where('auditable_type', (new $model)->getMorphClass())->whereIn('auditable_id', $of($model)));
                }
            })
            ->latest('created_at')->latest('id')->paginate($this->perPage($request));

        $types = [$customer->getMorphClass() => 'customer'];
        foreach ($subjects as $model => $type) {
            $types[(new $model)->getMorphClass()] = $type;
        }
        $packages = Package::withoutGlobalScopes()->pluck('name', 'id');
        $value = fn (string $field, $v) => $field === 'package_id' ? ($packages[$v] ?? null) : (is_scalar($v) ? $v : null);
        $logs->through(fn (AuditLog $log) => [
            'id' => $log->id, 'action' => $log->action, 'type' => $types[$log->auditable_type] ?? null,
            'user' => $log->user?->name, 'created_at' => $log->created_at->toIso8601String(),
            'changes' => collect(self::FIELDS)
                ->filter(fn ($f) => array_key_exists($f, $log->new_values ?? []))
                ->reject(fn ($f) => ! $money && in_array($f, ['monthly_fee', 'discount'], true))
                ->map(fn ($f) => ['field' => $f, 'old' => $value($f, $log->old_values[$f] ?? null), 'new' => $value($f, $log->new_values[$f])])
                ->values(),
        ]);

        return $this->paged($logs);
    }
}
