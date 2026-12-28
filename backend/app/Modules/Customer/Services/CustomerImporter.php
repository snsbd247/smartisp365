<?php

namespace App\Modules\Customer\Services;

use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Support\Rules;
use App\Modules\Notification\Services\CustomerNotifier;
use App\Modules\Package\Models\Package;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;
use ZipArchive;

/**
 * Excel/CSV থেকে আগের কাস্টমার আনা। প্রথমে dry run: ভুলগুলো সারি নম্বরসহ দেখায়।
 * ভুল সারি বাদ দিয়ে বাকিগুলো ঢোকে; একই কোড/ইউজারনেম আবার এলে বাদ যায়, তাই ফাইল ঠিক করে আবার দেওয়া নিরাপদ।
 */
class CustomerImporter
{
    /** xlsx এর ভেতরের সব XML মিলে সর্বোচ্চ কত বড় হতে পারে */
    private const MAX_UNZIPPED = 200_000_000;

    /** এক ফাইল কতগুণ চেপে থাকলে সন্দেহজনক */
    private const MAX_RATIO = 250;

    public const COLUMNS = [
        'code', 'name', 'father_name', 'mobile', 'alt_mobile', 'nid_number', 'address', 'branch', 'zone', 'area', 'package',
        'username', 'password', 'ip_address', 'mac_address', 'monthly_fee', 'discount', 'billing_day', 'connection_date', 'expiry_date', 'due', 'status', 'notes',
    ];

    private const MAX_ROWS = 20000;

    private const MAX_ERRORS = 200;

    /** এত সারি একসাথে commit; প্রতি সারিতে আলাদা commit করলে ডিস্কের কারণে ৭০০০ জনে ১০+ মিনিট লাগে */
    private const BATCH = 250;

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    /** @var array<string, array<string, true>>  এই ফাইলেই আগে এসেছে */
    private array $seen = [];

    public function __construct(private CustomerRegistrar $registrar, private BillingService $billing) {}

    /** @return array{total: int, imported: int, failed: int, errors: list<array{row: int, name: string, message: string}>} */
    public function run(string $path, string $extension, bool $commit, ?int $branchId): array
    {
        $result = ['total' => 0, 'imported' => 0, 'failed' => 0, 'errors' => []];
        $this->cache = $this->seen = [];

        foreach (LazyCollection::make(fn () => yield from $this->rows($path, $extension))->chunk(self::BATCH) as $rows) {
            $work = function () use ($rows, $commit, $branchId, &$result) {
                $this->batch($rows, $commit, $branchId, $result);
            };
            // ইমপোর্টে কাস্টমারদের SMS যায় না (বিল, লাইন বন্ধ ইত্যাদি)
            CustomerNotifier::muted(fn () => $commit ? DB::transaction($work) : $work());
        }
        if ($commit) {
            AuditLogger::log('customers_imported', null, [], ['imported' => $result['imported'], 'failed' => $result['failed']]);
        }

        return $result;
    }

    /** @param  iterable<int, array<string, mixed>>  $rows */
    private function batch(iterable $rows, bool $commit, ?int $branchId, array &$result): void
    {
        foreach ($rows as $number => $row) {
            $result['total']++;
            try {
                $data = $this->validate($row, $branchId);
                if ($commit) {
                    DB::transaction(fn () => $this->store($data)); // savepoint: এই সারি ব্যর্থ হলে শুধু এটাই ফেরে
                }
                $result['imported']++;
            } catch (Throwable $e) {
                $result['failed']++;
                if (! $e instanceof ValidationException) {
                    report($e);
                }
                if (count($result['errors']) < self::MAX_ERRORS) {
                    $result['errors'][] = [
                        'row' => $number, 'name' => (string) ($row['name'] ?? ''),
                        'message' => $e instanceof ValidationException ? implode(' · ', $e->validator->errors()->all()) : 'সংরক্ষণ করা যায়নি',
                    ];
                }
            }
        }
    }

    /**
     * xlsx আসলে zip; ভেতরের XML বড় হলে বা অস্বাভাবিক চেপে থাকলে পড়ার আগেই ফিরিয়ে দেওয়া হয়।
     * openspout এর জানা দুর্বলতা (বানানো ফাইলে অসংখ্য attribute দিয়ে মেমোরি শেষ) এতে কাজে লাগে না।
     * ঠিকঠাক ফাইলে ৭,০০০ সারির শিটও ১০ MB এর নিচে থাকে।
     */
    private function guardArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'ফাইলটা পড়া যায়নি, আবার সেভ করে দিন']);
        }
        $total = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $size = (int) ($stat['size'] ?? 0);
                $packed = max(1, (int) ($stat['comp_size'] ?? 0));
                $total += $size;
                if ($total > self::MAX_UNZIPPED || ($size > 1_000_000 && $size / $packed > self::MAX_RATIO)) {
                    throw ValidationException::withMessages(['file' => 'ফাইলটা স্বাভাবিক Excel এর মতো নয়। Excel এ খুলে নতুন করে সেভ করে দিন।']);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /** @return iterable<int, array<string, mixed>>  Excel এর সারি নম্বর => [কলাম => মান] */
    private function rows(string $path, string $extension): iterable
    {
        if ($extension !== 'csv') {
            $this->guardArchive($path);
        }
        $reader = $extension === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $header = null;
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = $row->toArray();
                    if ($header === null) {
                        $header = array_map(fn ($cell) => strtolower(trim(str_replace("\u{FEFF}", '', (string) $cell))), $cells);
                        if (! in_array('name', $header, true) || ! in_array('mobile', $header, true)) {
                            throw ValidationException::withMessages(['file' => 'প্রথম সারিতে কলামের নাম (name, mobile, …) থাকতে হবে। নমুনা ফাইল দেখুন।']);
                        }

                        continue;
                    }
                    $data = [];
                    foreach ($header as $i => $name) {
                        $cell = $cells[$i] ?? null;
                        $data[$name] = is_string($cell) ? trim($cell) : $cell;
                    }
                    if (array_filter($data, fn ($v) => $v !== null && $v !== '') === []) {
                        continue;
                    }
                    if ($number > self::MAX_ROWS) {
                        throw ValidationException::withMessages(['file' => 'একবারে সর্বোচ্চ ২০,০০০ সারি দেওয়া যাবে']);
                    }
                    yield $number => $data;
                }

                return; // শুধু প্রথম শিট
            }
        } finally {
            $reader->close();
        }
    }

    /** @return array<string, mixed> */
    private function validate(array $row, ?int $branchId): array
    {
        $data = array_map(fn ($v) => $v === '' ? null : $v, array_intersect_key($row, array_flip(self::COLUMNS))) + array_fill_keys(self::COLUMNS, null);
        foreach (['code', 'name', 'father_name', 'nid_number', 'address', 'branch', 'zone', 'area', 'package', 'username', 'password', 'ip_address', 'notes'] as $field) {
            $data[$field] = $data[$field] === null ? null : trim(is_float($data[$field]) ? sprintf('%.0f', $data[$field]) : (string) $data[$field]);
        }
        $data['mobile'] = Rules::mobile($data['mobile']);
        $data['alt_mobile'] = Rules::mobile($data['alt_mobile']);
        $data['mac_address'] = Rules::mac($data['mac_address']);
        $data['status'] = strtolower((string) ($data['status'] ?? 'active'));
        $badDates = [];
        foreach (['connection_date', 'expiry_date'] as $field) {
            $date = $this->date($data[$field]);
            if ($date === false) {
                $badDates[$field] = "তারিখ \"{$data[$field]}\" বোঝা যায়নি, দিন-মাস-বছর লিখুন";
            }
            $data[$field] = $date ?: null;
        }

        $branch = $branchId
            ? $this->find('branch', (string) $branchId, fn () => Branch::find($branchId))
            : $this->find('branch', mb_strtolower((string) $data['branch']), fn () => Branch::where('code', $data['branch'])->orWhere('name', $data['branch'])->first());
        $package = $data['package'] ? $this->find('package', mb_strtolower($data['package']), fn () => Package::where('name', $data['package'])->first()) : null;
        $login = $package && in_array($package->connection_type, ['pppoe', 'hotspot'], true);

        $validator = Validator::make($data, [
            'code' => ['nullable', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:customers,code'],
            'name' => ['required', 'max:150'],
            'father_name' => ['nullable', 'max:150'],
            'mobile' => ['required', Rules::MOBILE],
            'alt_mobile' => ['nullable', Rules::MOBILE],
            'nid_number' => ['nullable', Rules::NID],
            'address' => ['nullable', 'max:500'],
            'zone' => ['nullable', 'max:100', 'required_with:area'],
            'area' => ['nullable', 'max:100'],
            'username' => [$login ? 'required' : 'nullable', 'max:100', Rules::USERNAME, 'unique:customer_services,username'],
            'password' => ['nullable', 'max:100'],
            'ip_address' => [$package?->connection_type === 'static' ? 'required' : 'nullable', 'ip'],
            'mac_address' => ['nullable', Rules::MAC],
            'monthly_fee' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'billing_day' => ['nullable', 'integer', 'between:1,28'],
            'connection_date' => ['nullable', 'date'],
            'expiry_date' => [$package && ! isset($badDates['expiry_date']) && ! in_array($data['status'], ['free', 'left'], true) ? 'required' : 'nullable', 'date'],
            'due' => ['nullable', 'numeric', 'min:0'],
            'status' => ['in:active,free,left'],
            'notes' => ['nullable', 'max:2000'],
        ], [], ['package' => 'প্যাকেজ']);
        $validator->after(function ($v) use ($data, $branch, $package, $badDates) {
            foreach ($badDates as $field => $message) {
                $v->errors()->add($field, $message);
            }
            if (! $branch) {
                $v->errors()->add('branch', "ব্রাঞ্চ \"{$data['branch']}\" পাওয়া যায়নি");
            }
            if ($data['package'] && ! $package) {
                $v->errors()->add('package', "প্যাকেজ \"{$data['package']}\" পাওয়া যায়নি");
            } elseif ($package && ! $package->isRecurring()) {
                $v->errors()->add('package', 'ভাউচারের প্যাকেজ দেওয়া যাবে না');
            }
            foreach (['code' => 'কোড', 'username' => 'ইউজারনেম'] as $field => $label) {
                $value = mb_strtolower((string) $data[$field]);
                if ($value !== '' && isset($this->seen[$field][$value])) {
                    $v->errors()->add($field, "{$label} \"{$data[$field]}\" এই ফাইলেই দুবার আছে");
                }
                $this->seen[$field][$value] = true;
            }
        });
        $validator->validate();

        return ['branch' => $branch, 'package' => $package] + $data;
    }

    private function store(array $data): void
    {
        // ৭০০০ কাস্টমারের আলাদা আলাদা audit লেখা হয় না; পুরো ইমপোর্টের একটাই এন্ট্রি
        Customer::withoutEvents(fn () => CustomerService::withoutEvents(fn () => Zone::withoutEvents(fn () => Area::withoutEvents(function () use ($data) {
            $zone = $data['zone'] ? $this->find('zone', $data['branch']->id.'|'.mb_strtolower($data['zone']),
                fn () => Zone::firstOrCreate(['branch_id' => $data['branch']->id, 'name' => $data['zone']], ['status' => 'active'])) : null;
            $area = $data['area'] && $zone ? $this->find('area', $zone->id.'|'.mb_strtolower($data['area']),
                fn () => Area::firstOrCreate(['zone_id' => $zone->id, 'parent_id' => null, 'name' => $data['area']], ['status' => 'active'])) : null;

            $customer = $this->registrar->create([
                'branch_id' => $data['branch']->id, 'zone_id' => $zone?->id, 'area_id' => $area?->id,
                'status' => $data['status'] === 'active' ? 'pending' : $data['status'],
            ] + array_intersect_key($data, array_flip(['code', 'name', 'father_name', 'mobile', 'alt_mobile', 'nid_number', 'address', 'connection_date', 'notes'])));

            if ($data['package']) {
                $service = $this->billing->openService($customer, [
                    'package_id' => $data['package']->id, 'connection_type' => $data['package']->connection_type,
                    'monthly_fee' => $data['monthly_fee'], 'discount' => (float) $data['discount'], 'billing_day' => $data['billing_day'],
                ] + array_intersect_key($data, array_flip(['username', 'password', 'ip_address', 'mac_address'])),
                    Carbon::today(), 'none', 0, $data['expiry_date']);
                if ($data['status'] === 'left') {
                    $service->update(['status' => 'disabled']);
                }
            }
            if ((float) $data['due'] > 0) {
                $this->billing->manualInvoice($customer, [['আগের বকেয়া', (float) $data['due'], 'previous_due']], Carbon::today());
            }
        }))));
    }

    /** বোঝা না গেলে false */
    private function date(mixed $value): Carbon|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value); // Excel এ তারিখের ফরম্যাট না থাকলে দিনের সংখ্যা আসে
        }
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y'] as $format) {
            if (Carbon::canBeCreatedFromFormat((string) $value, $format)) {
                return Carbon::createFromFormat('!'.$format, (string) $value);
            }
        }

        return false;
    }

    private function find(string $type, string $key, callable $load): mixed
    {
        return $this->cache[$type][$key] ??= $load();
    }
}
