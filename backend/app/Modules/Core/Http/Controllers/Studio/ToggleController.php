<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Btrc\Models\LogSource;
use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Integration\Models\ApiClient;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Package\Models\Package;
use App\Modules\Payment\Models\MfsDevice;
use App\Modules\Portal\Models\MediaServer;
use App\Modules\Portal\Models\PortalNotice;
use App\Modules\Support\Models\TicketCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * তালিকার "চালু / বন্ধ" বাটন: পুরো ফর্ম না পাঠিয়ে শুধু অবস্থা বদলানো।
 * যেগুলোর সাথে অন্য কাজও আছে (ইউজার, রাউটার, OLT) সেগুলো নিজের কন্ট্রোলারে (…/status)।
 */
class ToggleController extends Controller
{
    use ApiResponse;

    /** ধরন => [মডেল, অনুমতি (যেকোনো একটা), কলাম, চালু মান, বন্ধ মান] */
    private const TYPES = [
        'packages' => [Package::class, ['packages.manage'], 'status', 'active', 'inactive'],
        'branches' => [Branch::class, ['branches.manage'], 'status', 'active', 'inactive'],
        'zones' => [Zone::class, ['branches.manage'], 'status', 'active', 'inactive'],
        'areas' => [Area::class, ['branches.manage'], 'status', 'active', 'inactive'],
        'products' => [Product::class, ['inventory.manage']],
        'warehouses' => [Warehouse::class, ['inventory.manage']],
        'vendors' => [Vendor::class, ['inventory.manage', 'accounts.manage']],
        'accounts' => [Account::class, ['accounts.manage']],
        'money' => [MoneyAccount::class, ['accounts.manage']],
        'dedicated-clients' => [DedicatedClient::class, ['accounts.manage'], 'status', 'active', 'closed'],
        'cms-pages' => [CmsPage::class, ['cms.manage'], 'status', 'published', 'draft'],
        'cms-banners' => [CmsBanner::class, ['cms.manage']],
        'cms-faqs' => [CmsFaq::class, ['cms.manage']],
        'portal-notices' => [PortalNotice::class, ['portal.manage']],
        'media-servers' => [MediaServer::class, ['portal.manage']],
        'sms-templates' => [SmsTemplate::class, ['settings.manage']],
        'ticket-categories' => [TicketCategory::class, ['settings.manage']],
        'mfs-devices' => [MfsDevice::class, ['settings.manage']],
        'api-clients' => [ApiClient::class, ['settings.manage']],
        'log-sources' => [LogSource::class, ['btrc.manage']],
    ];

    public function __invoke(Request $request, string $type, int $id): JsonResponse
    {
        [$model, $permissions, $column, $on, $off] = (self::TYPES[$type] ?? abort(404)) + [2 => 'is_active', 3 => true, 4 => false];
        abort_unless($request->user()->canAny($permissions), 403);
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        $row = $model::findOrFail($id);
        abort_unless($this->sees($request, $row), 403);
        if (! $active && ($why = $this->blocked($row))) {
            return $this->fail($why, 409);
        }

        $row->{$column} = $active ? $on : $off;
        if ($row instanceof CmsPage && $active) {
            $row->published_at ??= now();
        }
        $row->save();
        if ($row instanceof MoneyAccount) {
            $row->account->update(['is_active' => $active]);
            if ($active && $row->methods) { // এর মধ্যে অন্য হিসাবে বাঁধা মাধ্যম সেখানেই থাকে
                $taken = MoneyAccount::whereKeyNot($row->id)->where('branch_id', $row->branch_id)->where('is_active', true)->pluck('methods')->flatten()->all();
                $row->update(['methods' => array_values(array_diff($row->methods, $taken))]);
            }
        }

        return $this->ok(['active' => $active], $active ? 'চালু হয়েছে' : 'বন্ধ করা হয়েছে');
    }

    /** ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের জিনিস বদলায়; সবার জন্য রাখা জিনিস (branch_id ফাঁকা) নয় */
    private function sees(Request $request, Model $row): bool
    {
        $own = $request->user()->branch_id;
        if ($own === null) {
            return true;
        }

        return match (true) {
            $row instanceof Branch => $row->id === $own,
            $row instanceof Area => $row->zone?->branch_id === $own,
            array_key_exists('branch_id', $row->getAttributes()) => $row->branch_id === $own,
            default => true,
        };
    }

    /** বন্ধ করা না গেলে কারণ (এডিট ফর্মের নিয়মগুলোই) */
    private function blocked(Model $row): ?string
    {
        if ($row instanceof Account) {
            return match (true) {
                (bool) $row->money => 'টাকার হিসাব "ক্যাশ ও ব্যাংক" পেজ থেকে বদলান',
                (bool) $row->system_key => 'এই খাতে নিজে থেকে হিসাব ওঠে, তাই বন্ধ করা যায় না',
                default => null,
            };
        }
        if ($row instanceof MoneyAccount && $row->is_active) {
            $balance = app(Journal::class)->balance($row->account_id);
            if ($balance != 0) {
                return 'এই হিসাবে ৳'.number_format($balance, 2).' আছে। আগে অন্য হিসাবে সরান।';
            }
            if ($row->type === 'cash' && MoneyAccount::where('type', 'cash')->where('is_active', true)->count() <= 1) {
                return 'অন্তত একটা ক্যাশ হিসাব চালু থাকতে হবে';
            }
        }
        if ($row instanceof Warehouse && StockBalance::where('warehouse_id', $row->id)->where('quantity', '!=', 0)->exists()) {
            return 'গুদামে মাল আছে, আগে অন্য গুদামে সরান';
        }
        if ($row instanceof SmsTemplate && $row->key === 'otp') {
            return 'OTP এর SMS বন্ধ করা যায় না';
        }

        return null;
    }
}
