<?php

namespace App\Modules\Core\Models;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\DedicatedPayment;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\Settlement;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Backup\Models\Backup;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerDocument;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Field\Models\Outage;
use App\Modules\Gis\Models\FiberCable;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Models\Splitter;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeeAdvance;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\PayrollRun;
use App\Modules\Hrm\Models\SalaryAdjustment;
use App\Modules\Integration\Models\ApiClient;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Network\Models\HotspotVoucherBatch;
use App\Modules\Network\Models\HotspotVoucherSale;
use App\Modules\Network\Models\IpPool;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Permission\Models\Role;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** অডিট লগ পেজের "ধরন" ফিল্টার → model; নতুন Auditable model হলে এখানে যোগ করুন */
    public const TYPES = [
        'user' => User::class,
        'role' => Role::class,
        'branch' => Branch::class,
        'zone' => Zone::class,
        'area' => Area::class,
        'reseller' => Reseller::class,
        'customer' => Customer::class,
        'backup' => Backup::class,
        'alert' => Alert::class,
        'package' => Package::class,
        'service' => CustomerService::class,
        'document' => CustomerDocument::class,
        'invoice' => Invoice::class,
        'payment' => Payment::class,
        'approval' => ApprovalRequest::class,
        'product' => Product::class,
        'product_category' => ProductCategory::class,
        'warehouse' => Warehouse::class,
        'vendor' => Vendor::class,
        'vendor_payment' => VendorPayment::class,
        'purchase' => PurchaseOrder::class,
        'product_sale' => ProductSale::class,
        'device' => CustomerDevice::class,
        'account' => Account::class,
        'money_account' => MoneyAccount::class,
        'voucher' => Voucher::class,
        'settlement' => Settlement::class,
        'vendor_bill' => VendorBill::class,
        'dedicated_client' => DedicatedClient::class,
        'dedicated_invoice' => DedicatedInvoice::class,
        'dedicated_payment' => DedicatedPayment::class,
        'router' => Router::class,
        'network_device' => NetworkDevice::class,
        'onu' => Onu::class,
        'ip_pool' => IpPool::class,
        'voucher_batch' => HotspotVoucherBatch::class,
        'voucher_sale' => HotspotVoucherSale::class,
        'outage' => Outage::class,
        'map_node' => MapNode::class,
        'fiber_cable' => FiberCable::class,
        'splitter' => Splitter::class,
        'employee' => Employee::class,
        'leave_type' => LeaveType::class,
        'leave_request' => LeaveRequest::class,
        'employee_advance' => EmployeeAdvance::class,
        'salary_adjustment' => SalaryAdjustment::class,
        'payroll_run' => PayrollRun::class,
        'cms_page' => CmsPage::class,
        'cms_banner' => CmsBanner::class,
        'cms_faq' => CmsFaq::class,
        'api_client' => ApiClient::class,
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
