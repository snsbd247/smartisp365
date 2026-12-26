<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Billing\Services\BillingService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\OutageService;
use App\Modules\Field\Services\RequestService;
use App\Modules\Field\Services\ServiceRequestService;
use App\Modules\Field\Services\WorkOrderService;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Services\TicketService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

/** টিকেট, নতুন সংযোগের আবেদন, মাঠের কাজ ও লাইনের সমস্যার নোটিশ */
final class Support
{
    /** [ধরনের নাম, বিষয়, বিবরণ, সমাধান, মাঠে যেতে হয়] */
    private const CASES = [
        ['ইন্টারনেট নেই', 'সকাল থেকে নেট নেই', 'রাউটারে লাল বাতি জ্বলছে', 'ড্রপ ক্যাবল কাটা ছিল, জোড়া দেওয়া হয়েছে', true], ['স্পিড কম', 'রাতে স্পিড অনেক কমে যায়', 'রাত ৮টার পর ভিডিও আটকে যায়', 'রাউটারের চ্যানেল বদলে দেওয়া হয়েছে, এখন ঠিক আছে', false],
        ['বারবার লাইন কেটে যায়', 'কিছুক্ষণ পরপর লাইন কেটে যায়', null, 'কানেক্টর ময়লা ছিল, নতুন কানেক্টর লাগানো হয়েছে', true], ['রাউটার / ONU সমস্যা', 'WiFi এর পাসওয়ার্ড বদলাতে চাই', null, 'ফোনে দেখিয়ে দেওয়া হয়েছে', false],
        ['বিল ও পেমেন্ট', 'টাকা দিয়েছি কিন্তু বিল বাকি দেখাচ্ছে', 'bKash এ পাঠিয়েছি', 'পেমেন্ট মিলিয়ে জমা দেওয়া হয়েছে', false], ['শিফটিং / নতুন সংযোগ', 'বাসা বদলেছি, লাইন সরাতে হবে', 'একই এলাকার পাশের গলি', 'নতুন বাসায় লাইন চালু হয়েছে', true],
    ];

    private const APPLICANTS = ['জসিম উদ্দিন', 'নাসরিন সুলতানা', 'আশরাফুল আলম', 'কাজী মাসুদ', 'শাহনাজ পারভীন', 'ওয়াহিদুজ্জামান', 'রিয়াজ মাহমুদ', 'হালিমা খাতুন', 'তৌহিদুল ইসলাম', 'মোস্তাফিজুর রহমান'];

    public function __construct(private DemoWorld $w, private TicketService $tickets, private RequestService $requests, private WorkOrderService $orders, private OutageService $outages, private BillingService $billing, private Stock $stock, private ServiceRequestService $asks) {}

    public function build(): void
    {
        $w = $this->w;
        $days = (int) $w->start->diffInDays($w->now);
        $total = max(12, (int) ($days / 4));
        for ($i = 0; $i < $total; $i++) {
            $at = $w->start->copy()->addDays(3 + (int) ($i * ($days - 4) / $total))->setTime(mt_rand(9, 19), mt_rand(0, 59));
            $w->on($at, fn () => $this->ticket($i, false));
        }
        foreach ([26, 9, 5, 2] as $i => $hours) { // এখনো চলছে
            $w->on($w->now->copy()->subHours($hours), fn () => $this->ticket($i, true));
        }
        $w->on($w->now->copy()->subMinutes(50), fn () => $this->today());
        $w->daily('23:20', fn () => Artisan::call('tickets:check'));
        foreach (self::APPLICANTS as $i => $name) {
            $at = $i < 6 ? $w->start->copy()->addDays(8 + (int) ($i * ($days - 20) / 6))->setTime(11, 10) : $w->now->copy()->subDays([5, 3, 1, 0][$i - 6])->subHours(4);
            $w->on($at, fn () => $this->apply($i, $name));
        }
        foreach ([[22, 'package', true], [12, 'transfer', true], [1, 'package', false], [0, 'transfer', false]] as $i => [$ago, $type, $decided]) {
            $w->on($w->now->copy()->subDays($ago)->subHours(3), fn () => $this->portalRequest($i, $type, $decided));
        }
        $w->on($w->start->copy()->addDays(37)->setTime(14, 5), fn () => $this->outage(['kind' => 'fault', 'title' => 'সাভার বাজারে ফাইবার কাটা', 'message' => 'রাস্তার কাজে ফাইবার কেটেছে, মেরামত চলছে।', 'scope_type' => 'zone', 'scope' => ['id' => $w->things['area.0']->zone_id]], 5, 'নতুন ফাইবার জোড়া দেওয়া হয়েছে'));
        $w->on($w->now->copy()->subDays(13)->setTime(2, 0), fn () => $this->outage(['kind' => 'planned', 'title' => 'আশুলিয়া রাউটার আপগ্রেড', 'message' => 'রাত ২টা থেকে ৩টা লাইন বন্ধ থাকবে।', 'scope_type' => 'branch', 'scope' => ['id' => $w->things['branch.1']->id]], 1, 'আপগ্রেড শেষ'));
        $w->on($w->now->copy()->subMinutes(75), fn () => $this->outage(['kind' => 'fault', 'title' => 'গেন্ডায় বিদ্যুৎ নেই', 'message' => 'বিদ্যুৎ এলেই লাইন চালু হবে।', 'scope_type' => 'zone', 'scope' => ['id' => $w->things['area.5']->zone_id], 'expected_at' => $w->now->copy()->addHours(2)], null, null));
    }

    private function ticket(int $i, bool $running): void
    {
        $w = $this->w;
        $customer = Customer::withoutGlobalScopes()->whereIn('status', ['active', 'suspended'])->orderBy('id')->skip(($i * 7 + ($running ? 3 : 0)) % 30)->first();
        [$category, $subject, $body, $fix, $visit] = self::CASES[$i % count(self::CASES)];
        $source = ['phone', 'portal', 'office', 'phone', 'staff'][$i % 5];
        $support = $w->as($w->users['support']);
        $technician = $w->users[$customer->branch_id === $w->things['branch.1']->id ? 'technician2' : ($i % 2 ? 'technician3' : 'technician')];
        // টেকনিশিয়ান ২ শুধু নিজের জোনে; বাকিটা অফিস দেখে
        $assignee = $visit ? $technician : $support;
        $ticket = $this->tickets->create(['customer_id' => $customer->id, 'customer_service_id' => $customer->services()->value('id'), 'category_id' => TicketCategory::where('name', $category)->value('id'), 'subject' => $subject, 'description' => $body], $source,
            $source === 'portal' ? null : $support);
        $assignee = $this->tickets->canAssign($assignee, $ticket) ? $assignee : $support;
        if ($running && $i === 3) {
            return; // এইমাত্র এসেছে, কাউকে দেওয়া হয়নি
        }
        $w->on(now()->addMinutes(mt_rand(5, 40)), function () use ($ticket, $assignee, $support, $visit) {
            $this->w->as($support);
            $ticket = Ticket::withoutGlobalScopes()->find($ticket->id);
            if (! $ticket->assigned_to && $assignee->id !== $support->id) {
                $this->tickets->assign($ticket, $assignee, $support, 'দ্রুত দেখুন');
            }
            $this->tickets->comment($ticket, 'আপনার অভিযোগ পেয়েছি, দেখা হচ্ছে।', false, [], $support);
            if ($visit && $assignee->id !== $support->id) {
                $order = $this->orders->create(['type' => $ticket->subject === self::CASES[5][1] ? 'shifting' : 'repair', 'ticket_id' => $ticket->id, 'assigned_to' => $assignee->id, 'scheduled_at' => now()->addHours(2)], $support);
                $this->visit($order, $assignee, 100, null);
            }
        });
        if ($running) {
            return;
        }
        $end = now()->addMinutes($i % 7 === 3 ? mt_rand(2000, 3500) : mt_rand(220, 900)); // কয়েকটা সময় (SLA) পার করে
        $w->on($end, function () use ($ticket, $assignee, $fix) {
            $by = $this->w->as($assignee);
            $ticket = Ticket::withoutGlobalScopes()->find($ticket->id);
            if ($ticket->isActive()) {
                $ticket->status === 'open' && $this->tickets->changeStatus($ticket, 'in_progress', $by);
                $this->tickets->changeStatus($ticket->fresh(), 'resolved', $by, $fix);
            }
        });
        $w->on($end->copy()->addMinutes(30), function () use ($ticket, $support, $i) {
            $ticket = Ticket::withoutGlobalScopes()->find($ticket->id);
            if ($ticket->status === 'resolved') {
                $i % 3 !== 2 && $this->tickets->rate($ticket, [5, 4, 5, 3, 5, 2][$i % 6], $i % 6 === 5 ? 'আসতে দেরি হয়েছে' : null, $support);
                $i % 2 && $this->tickets->changeStatus($ticket->fresh(), 'closed', $support);
            }
        });
    }

    /** কাস্টমার পোর্টাল থেকে প্যাকেজ বদল বা লাইন সরানোর অনুরোধ */
    private function portalRequest(int $i, string $type, bool $decided): void
    {
        $w = $this->w;
        $customer = Customer::withoutGlobalScopes()->with('services.package')->where('branch_id', $w->things['branch.0']->id)->where('status', 'active')->whereNull('reseller_id')
            ->whereHas('services', fn ($q) => $q->withoutGlobalScopes()->where('connection_type', 'pppoe')->where('status', 'active'))->orderBy('id')->skip(4 + $i * 3)->first();
        $line = $customer->services->firstWhere('connection_type', 'pppoe');
        $request = $type === 'transfer'
            ? $this->asks->transfer($customer, $line->id, ['address' => 'বাসা '.(40 + $i).', নতুন পাড়া, সাভার', 'preferred_date' => now()->addDays(2)->toDateString(), 'note' => 'মাসের শেষে বাসা বদলাচ্ছি'], null)
            : $this->asks->changePackage($customer, $line->id, ServiceRequestService::packages(['pppoe'])->whereKeyNot($line->package_id)->orderByDesc('price')->value('id'), 'আরো বেশি গতি দরকার', null);
        if (! $decided) {
            return;
        }
        $w->on(now()->addMinutes(90), function () use ($request, $type) {
            $support = $this->w->as($this->w->users['support']);
            $technician = $this->w->users['technician'];
            $this->asks->approve($request, $type === 'package' ? ['reply' => 'প্যাকেজ বদলে দেওয়া হয়েছে'] : ['charge' => 500, 'assigned_to' => $technician->id, 'scheduled_at' => now()->addDay()->setTime(11, 0)], $support);
            if ($type === 'transfer') {
                $this->visit($request->fresh()->order, $technician, 1200, null);
            }
        });
    }

    /** আজ টেকনিশিয়ানদের হাতে থাকা কাজ */
    private function today(): void
    {
        $w = $this->w;
        $support = $w->as($w->users['support']);
        foreach (['technician' => 0, 'technician3' => 0, 'technician2' => 1] as $key => $branch) {
            $customer = Customer::withoutGlobalScopes()->where('branch_id', $w->things["branch.{$branch}"]->id)->where('status', 'active')->whereNotIn('id', Ticket::withoutGlobalScopes()->whereIn('status', Ticket::ACTIVE)->pluck('customer_id'))->orderBy('id')->skip(ord($key[-1]) % 5)->first();
            $ticket = $this->tickets->create(['customer_id' => $customer->id, 'customer_service_id' => $customer->services()->value('id'), 'category_id' => TicketCategory::where('name', self::CASES[0][0])->value('id'), 'subject' => self::CASES[0][1], 'description' => self::CASES[0][2]], 'phone', $support);
            $by = $w->users[$key];
            if ($this->tickets->canAssign($by, $ticket)) {
                $this->tickets->assign($ticket, $by, $support, 'আজই দেখুন');
                $this->orders->create(['type' => 'repair', 'ticket_id' => $ticket->id, 'assigned_to' => $by->id, 'scheduled_at' => now()->addHours(2)], $support);
            }
        }
    }

    /** টেকনিশিয়ান যায়, ছবি তোলে, কাজ শেষ করে */
    private function visit(WorkOrder $order, $technician, int $delay, ?callable $then): void
    {
        $w = $this->w;
        $w->on(now()->addMinutes($delay), function () use ($order, $technician, $then) {
            $by = $this->w->as($technician);
            $order = WorkOrder::withoutGlobalScopes()->find($order->id);
            if ($order->status !== 'open') {
                return;
            }
            $this->orders->checkIn($order, $order->lat === null ? null : $order->lat + 0.0002, $order->lng, 12, $by);
            $this->w->on(now()->addMinutes(mt_rand(30, 80)), function () use ($order, $by, $then) {
                $this->w->as($by);
                $order = WorkOrder::withoutGlobalScopes()->find($order->id);
                if ($order->status !== 'in_progress') {
                    return;
                }
                $photo = UploadedFile::fake()->createWithContent('demo-work.jpg', $this->w->picture('DEMO WORK PHOTO', [15, 118, 110], [30, 41, 59], 640, 420));
                $this->orders->addPhotos($order, [$photo], $by);
                $result = $order->type === 'survey' ? ['feasible' => true, 'cable_m' => mt_rand(40, 150), 'point' => 'মোড়ের স্প্লিটার বক্স', 'note' => 'লাইন দেওয়া যাবে'] : ['signal' => '-'.mt_rand(18, 23).' dBm', 'cable_m' => mt_rand(10, 90), 'note' => 'কাজ শেষ, কাস্টমার নেট চালিয়ে দেখেছেন'];
                $this->orders->complete($order, $result, $by, false);
                $then && $then();
            });
        });
    }

    private function apply(int $i, string $name): void
    {
        $w = $this->w;
        $office = $w->as($w->users['manager']);
        $area = $w->things['area.'.($i * 3 % 7)];
        $center = $w->things['branch.0'];
        $request = $this->requests->create(['name' => $name, 'mobile' => $w->mobile(600 + $i), 'address' => 'হোল্ডিং '.(20 + $i).', '.$area->name.', সাভার', 'zone_id' => $area->zone_id, 'area_id' => $area->id, 'lat' => $center->lat + $i / 2500, 'lng' => $center->lng - $i / 2200,
            'package_id' => $w->things['package.'.['home10', 'home20', 'home30'][$i % 3]]->id, 'note' => $i % 2 ? 'বিকেলে ফোন দিলে ভালো' : null], ['website', 'phone', 'office', 'website'][$i % 4], $i % 4 === 0 || $i % 4 === 3 ? null : $office, $i % 4 ? null : '203.0.113.9');
        if ($i >= 8) {
            return; // নতুন, এখনো দেখা হয়নি
        }
        if ($i === 3) {
            $w->on(now()->addHours(5), fn () => $this->requests->reject(ConnectionRequest::withoutGlobalScopes()->find($request->id), 'ওই গলিতে এখনো ফাইবার যায়নি', $office));

            return;
        }
        $technician = $w->users[$i % 2 ? 'technician3' : 'technician'];
        $w->on(now()->addMinutes(50), function () use ($request, $technician, $office, $i) {
            $order = $this->requests->schedule(ConnectionRequest::withoutGlobalScopes()->find($request->id), 'survey', ['assigned_to' => $technician->id, 'scheduled_at' => now()->addHours(3)], $office);
            $i === 7 || $this->visit($order, $technician, 150, fn () => $i < 6 && $this->connect($request->id, $technician));
        });
    }

    /** সার্ভের পর: অনুমোদন, কানেকশন, লাইন বসানো */
    private function connect(int $requestId, $technician): void
    {
        $this->w->on(now()->addMinutes(60), function () use ($requestId, $technician) {
            $office = $this->w->as($this->w->users['manager']);
            $request = ConnectionRequest::withoutGlobalScopes()->find($requestId);
            $customer = $this->requests->approve($request, ['branch_id' => $request->branch_id, 'zone_id' => $request->zone_id, 'area_id' => $request->area_id, 'note' => 'ঠিক আছে'], $office);
            $order = $this->requests->schedule($request->fresh(), 'installation', ['assigned_to' => $technician->id, 'scheduled_at' => now()->addHours(18)], $office);
            $this->visit($order, $technician, 18 * 60, function () use ($customer, $request) {
                $this->w->as($this->w->admin);
                $this->billing->openService($customer->fresh(), ['package_id' => $request->package_id, 'connection_type' => 'pppoe', 'router_id' => $this->w->things['router.0']->id, 'username' => 'demo'.(100 + $request->id), 'password' => (string) mt_rand(100000, 999999),
                    'mac_address' => $this->w->mac('B0:4E:26')], today(), 'full', 500);
                $this->stock->install($customer->fresh(), 0, false);
                CustomerService::withoutGlobalScopes()->where('customer_id', $customer->id)->exists() && $this->billing->pay($customer->fresh(), (float) $customer->fresh()->balance, 'cash', $this->w->users['collector']->id);
            });
        });
    }

    private function outage(array $data, ?int $hours, ?string $resolution): void
    {
        $by = $this->w->admin;
        $outage = $this->outages->open($data + ['starts_at' => now()], $by);
        $hours && $this->w->on(Carbon::now()->addHours($hours), fn () => $this->outages->resolve($outage->fresh(), $resolution, null, $by));
    }
}
