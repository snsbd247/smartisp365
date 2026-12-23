<?php

namespace App\Modules\Support\Services;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\Panel;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Notification\Services\CustomerNotifier;
use App\Modules\Notification\Services\Notify;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Models\TicketComment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * টিকেটের সব নিয়ম এক জায়গায় — Studio, স্টাফ অ্যাপ, রিসেলার প্যানেল (আর ধাপ ৪ এ কাস্টমার পোর্টাল) একই সার্ভিস ডাকে।
 * প্রতিটা বদল ticket_events এ যায় (কে, কখন, আগে/পরে); সময় পার হলে অ্যালার্ট ও Telegram (`tickets:check`)।
 */
final class TicketService
{
    /** কোন অবস্থা থেকে কোথায় নেওয়া যায় */
    public const MOVES = [
        'open' => ['in_progress', 'resolved', 'closed'],
        'in_progress' => ['open', 'resolved', 'closed'],
        'resolved' => ['closed', 'open'],
        'closed' => ['open'],
    ];

    /** একবারে সর্বোচ্চ কয়টা ছবি/ফাইল */
    public const MAX_FILES = 5;

    /** ছবি ও PDF, সর্বোচ্চ ৮MB (frontend ছবি ছোট করে পাঠায়) */
    public const FILE_RULES = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'];

    public function __construct(private AlertCenter $alerts) {}

    /**
     * @param  array<string, mixed>  $data  customer_id, customer_service_id, category_id, priority, subject, description,
     *                                      assigned_to, branch_id, zone_id, area_id
     * @param  UploadedFile[]  $files
     */
    public function create(array $data, string $source, ?User $by, array $files = []): Ticket
    {
        $customer = isset($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : null; // BranchScope: নিজের সীমার কাস্টমার
        $service = $this->service($customer, $data['customer_service_id'] ?? null);
        $category = $this->category($data['category_id'] ?? null);
        $subject = trim((string) ($data['subject'] ?? '')) ?: $category?->name;
        if (! $subject) {
            throw ValidationException::withMessages(['subject' => 'বিষয় লিখুন বা ধরন বাছুন']);
        }
        $priority = $data['priority'] ?? $category?->priority ?? 'medium';
        $location = $customer ? $customer->only(['branch_id', 'zone_id', 'area_id', 'reseller_id']) : $this->location($data, $by);
        $assignee = empty($data['assigned_to']) ? null : User::find($data['assigned_to']);
        if (! empty($data['assigned_to']) && ! $assignee) {
            throw ValidationException::withMessages(['assigned_to' => 'ইউজার পাওয়া যায়নি']);
        }

        return DB::transaction(function () use ($data, $source, $by, $files, $customer, $service, $category, $subject, $priority, $location, $assignee) {
            $ticket = Ticket::create($location + [
                'customer_id' => $customer?->id,
                'customer_service_id' => $service?->id,
                'category_id' => $category?->id,
                'subject' => mb_substr($subject, 0, 200),
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'priority' => $priority,
                'status' => 'open',
                'source' => $source,
                'created_by' => $by?->id,
                'sla_due_at' => now()->addHours($this->slaHours($priority, $category)),
            ]);
            $ticket->update(['number' => 'TK'.str_pad((string) $ticket->id, 6, '0', STR_PAD_LEFT)]);
            $this->event($ticket, 'created', $by, null, $source, null, $source === 'portal' ? $customer : null);
            if ($assignee) {
                $this->assign($ticket, $assignee, $by);
            }
            $this->storeFiles($ticket, null, $files, $by);
            if ($customer) {
                app(CustomerNotifier::class)->ticket($ticket, 'ticket_created'); // টেমপ্লেট চালু থাকলে কাস্টমারকে SMS
            }

            return $ticket;
        });
    }

    /** বিষয়, বিবরণ, ধরন ও অগ্রাধিকার বদল; ধরন/অগ্রাধিকার বদলালে SLA আবার হিসাব (তৈরির সময় থেকে) */
    public function update(Ticket $ticket, array $data, User $by): void
    {
        $category = array_key_exists('category_id', $data)
            ? ($data['category_id'] == $ticket->category_id ? $ticket->category : $this->category($data['category_id']))
            : $ticket->category;
        $priority = $data['priority'] ?? $ticket->priority;
        $fields = ['category_id' => $category?->id, 'priority' => $priority];
        if (array_key_exists('subject', $data)) {
            $fields['subject'] = mb_substr(trim((string) $data['subject']) ?: ($category?->name ?? $ticket->subject), 0, 200);
        }
        if (array_key_exists('description', $data)) {
            $fields['description'] = trim((string) $data['description']) ?: null;
        }

        DB::transaction(function () use ($ticket, $by, $category, $priority, $fields) {
            $categoryChanged = $category?->id != $ticket->category_id;
            $slaChanged = $categoryChanged || $priority !== $ticket->priority;
            if ($categoryChanged) {
                $this->event($ticket, 'category', $by, $ticket->category?->name, $category?->name);
            }
            if ($priority !== $ticket->priority) {
                $this->event($ticket, 'priority', $by, $ticket->priority, $priority);
            }
            if ($slaChanged && $ticket->isActive()) {
                $due = $this->slaStart($ticket)->copy()->addHours($this->slaHours($priority, $category));
                $fields['sla_due_at'] = $due;
                if ($due->isFuture()) { // নতুন সময় এখনো বাকি — আর "সময় পার" নয়
                    $fields['sla_breached_at'] = null;
                    $this->alerts->resolve($this->alertKey($ticket));
                }
            }
            $ticket->update($fields);
        });
    }

    public function assign(Ticket $ticket, ?User $assignee, ?User $by, ?string $note = null): void
    {
        if ($assignee && ! $this->canAssign($assignee, $ticket)) {
            throw ValidationException::withMessages(['assigned_to' => 'এই ইউজারকে এই টিকেট দেওয়া যায় না']);
        }
        if ($ticket->assigned_to == $assignee?->id) {
            return;
        }
        $old = $ticket->assignee?->name;
        $ticket->update(['assigned_to' => $assignee?->id, 'assigned_at' => $assignee ? now() : null]);
        $this->event($ticket, 'assigned', $by, $old, $assignee?->name, $note);
        if ($assignee) {
            Notify::user($assignee, 'ticket_assigned', "টিকেট {$ticket->number} আপনাকে দেওয়া হয়েছে", $ticket->subject, self::link($ticket, $assignee));
        }
    }

    /** নোটিফিকেশনে টিকেট খোলার লিংক, যার কাছে যাচ্ছে তার প্যানেলে */
    public static function link(Ticket $ticket, User $user): string
    {
        return match ($user->panel()) {
            Panel::STAFF => "/staff/tickets/{$ticket->id}",
            Panel::RESELLER => "/reseller/tickets?id={$ticket->id}",
            default => "/studio/support/tickets?id={$ticket->id}",
        };
    }

    /** কাস্টমার বা রিসেলারের কাজের খবর দায়িত্বে থাকা জনকে; অফিসের কাজের খবর রিসেলারকে */
    private function tell(Ticket $ticket, ?User $by, ?Customer $customer, string $kind, string $title, ?string $body = null): void
    {
        $outside = $customer !== null || $by?->panel() === Panel::RESELLER;
        if ($outside) {
            if ($assignee = $ticket->assignee) {
                Notify::user($assignee, $kind, $title, $body, self::link($ticket, $assignee));
            }

            return;
        }
        if ($ticket->reseller_id && ($reseller = Reseller::withoutGlobalScopes()->find($ticket->reseller_id)) && $reseller->user) {
            Notify::user($reseller->user, $kind, $title, $body, self::link($ticket, $reseller->user));
        }
    }

    public function changeStatus(Ticket $ticket, string $to, ?User $by, ?string $note = null, ?Customer $customer = null): void
    {
        $from = $ticket->status;
        if (! in_array($to, self::MOVES[$from] ?? [], true)) {
            throw ValidationException::withMessages(['status' => 'এই অবস্থা থেকে সেখানে নেওয়া যায় না']);
        }
        if (trim((string) $note) === '' && ($to === 'resolved' || ($to === 'open' && ! $ticket->isActive()))) {
            throw ValidationException::withMessages(['note' => $to === 'resolved' ? 'কী করে সমাধান হলো লিখুন' : 'কেন আবার খোলা হচ্ছে লিখুন']);
        }
        $fields = ['status' => $to];
        if (in_array($to, ['resolved', 'closed'], true)) {
            $fields['resolved_at'] = $ticket->resolved_at ?? now();
            if ($to === 'closed') {
                $fields['closed_at'] = now();
            }
            // শিডিউলার না চললেও দেরিতে সমাধান রিপোর্টে "সময় পার" হিসেবে আসে
            if (! $ticket->sla_breached_at && $ticket->sla_due_at?->lt($fields['resolved_at'])) {
                $fields['sla_breached_at'] = $ticket->sla_due_at;
            }
        } elseif (! $ticket->isActive()) {
            // আবার খোলা: আগের সমাধান ও রেটিং মুছে যায় (ইতিহাসে থাকে); সময়সীমা এখন থেকে নতুন করে শুরু
            $fields += ['resolved_at' => null, 'closed_at' => null, 'rating' => null, 'rating_note' => null, 'rated_at' => null,
                'sla_due_at' => now()->addHours($this->slaHours($ticket->priority, $ticket->category)), 'sla_breached_at' => null];
        }

        DB::transaction(function () use ($ticket, $fields, $by, $from, $to, $note, $customer) {
            $ticket->update($fields);
            $this->event($ticket, 'status', $by, $from, $to, $note, $customer);
            if ($to === 'resolved') {
                app(CustomerNotifier::class)->ticket($ticket, 'ticket_resolved');
                $this->tell($ticket, $by, $customer, 'ticket_resolved', "টিকেট {$ticket->number} সমাধান হয়েছে", $note);
            } elseif ($to === 'open' && in_array($from, ['resolved', 'closed'], true)) {
                $this->tell($ticket, $by, $customer, 'ticket_reopened', "টিকেট {$ticket->number} আবার খোলা হয়েছে", $note);
            }
        });
        if (! $ticket->isActive()) {
            $this->alerts->resolve($this->alertKey($ticket));
        }
    }

    /** @param UploadedFile[] $files */
    public function comment(Ticket $ticket, ?string $body, bool $internal, array $files, ?User $by, ?Customer $customer = null): TicketComment
    {
        $body = trim((string) $body);
        if ($body === '' && ! $files) {
            throw ValidationException::withMessages(['body' => 'কিছু লিখুন বা ছবি দিন']);
        }

        return DB::transaction(function () use ($ticket, $body, $internal, $files, $by, $customer) {
            $comment = $ticket->comments()->create([
                'user_id' => $by?->id, 'customer_id' => $customer?->id, 'body' => $body ?: null, 'is_internal' => $internal,
            ]);
            $this->storeFiles($ticket, $comment, $files, $by);
            $ticket->touch();
            if (! $internal) {
                $this->tell($ticket, $by, $customer, 'ticket_reply', "টিকেট {$ticket->number} এ নতুন উত্তর", $body ?: 'ছবি দেওয়া হয়েছে');
            }

            return $comment;
        });
    }

    /** কাস্টমারের রেটিং (Studio তে ফোনে জেনে, পরে পোর্টাল থেকে কাস্টমার নিজে) */
    public function rate(Ticket $ticket, int $rating, ?string $note, ?User $by, ?Customer $customer = null): void
    {
        abort_if($ticket->isActive(), 409, 'সমাধান হওয়ার পর রেটিং দেওয়া যায়');
        DB::transaction(function () use ($ticket, $rating, $note, $by, $customer) {
            $old = $ticket->rating;
            $ticket->update(['rating' => $rating, 'rating_note' => trim((string) $note) ?: null, 'rated_at' => now()]);
            $this->event($ticket, 'rated', $by, $old ? (string) $old : null, (string) $rating, $note, $customer);
        });
    }

    /**
     * শিডিউলার (প্রতি ৫ মিনিট): সময় পার হওয়া টিকেটে অ্যালার্ট + Telegram, "সমাধান হয়েছে" পুরোনো হলে বন্ধ।
     *
     * @return array{breached: int, closed: int}
     */
    public function check(): array
    {
        $breached = 0;
        Ticket::withoutGlobalScopes()->whereIn('status', Ticket::ACTIVE)->whereNull('sla_breached_at')->where('sla_due_at', '<', now())
            ->with(['customer' => fn ($q) => $q->withoutGlobalScopes(), 'customer.area', 'area', 'zone', 'assignee'])
            ->chunkById(200, function ($tickets) use (&$breached) {
                foreach ($tickets as $ticket) {
                    DB::transaction(function () use ($ticket) {
                        $ticket->update(['sla_breached_at' => now()]);
                        $this->event($ticket, 'sla_breached', null);
                    });
                    $this->alerts->raise($this->alertKey($ticket), 'ticket',
                        in_array($ticket->priority, ['high', 'urgent'], true) ? Alert::CRITICAL : Alert::WARNING, $this->slaMessage($ticket));
                    $breached++;
                }
            });

        $closed = 0;
        $days = (int) TicketSettings::get('auto_close_days');
        if ($days > 0) {
            Ticket::withoutGlobalScopes()->where('status', 'resolved')->where('resolved_at', '<', now()->subDays($days))
                ->chunkById(200, function ($tickets) use (&$closed, $days) {
                    foreach ($tickets as $ticket) {
                        $this->changeStatus($ticket, 'closed', null, "{$days} দিনে নতুন কোনো অভিযোগ আসেনি, নিজে বন্ধ হয়েছে");
                        $closed++;
                    }
                });
        }
        $this->alerts->flush();

        return compact('breached', 'closed');
    }

    /** কাকে টিকেট দেওয়া যায়: চালু স্টাফ (টেকনিশিয়ান ইত্যাদি) আর টিকেট দেখার অনুমতিসহ Studio ইউজার, যারা টিকেটটা দেখতে পায় */
    public function canAssign(User $user, Ticket $ticket): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        return match ($user->panel()) {
            Panel::STAFF => $ticket->branch_id === null || $user->seesBranch($ticket->branch_id),
            Panel::STUDIO => $user->seesBranch($ticket->branch_id) && $user->can('tickets.view')
                && ($ticket->zone_id === null && $ticket->area_id === null ? ! $user->locationScope() : $user->allowsLocation($ticket->zone_id, $ticket->area_id)),
            default => false,
        };
    }

    /** ফর্মের তালিকা: actor এর ব্রাঞ্চের (বা সব ব্রাঞ্চের) স্টাফ ও টিকেট দেখার অনুমতিসহ Studio ইউজার */
    public function assignees(User $actor): Collection
    {
        return User::with(['roles.permissions', 'permissions', 'branch'])->where('status', 'active')
            ->when($actor->branch_id, fn ($q, $branch) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch)))
            ->orderBy('name')->get()
            ->filter(fn (User $u) => $u->panel() === Panel::STAFF || ($u->panel() === Panel::STUDIO && $u->can('tickets.view')))
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'panel' => $u->panel(), 'branch_id' => $u->branch_id,
                'role' => Panel::ROLE_LABELS[$u->roles->first()?->name] ?? null,
            ])->values();
    }

    public function slaHours(string $priority, ?TicketCategory $category): int
    {
        return $category?->sla_hours ?: (int) TicketSettings::get("sla_{$priority}");
    }

    /** সময়সীমা কখন থেকে গোনা হয়: টিকেট খোলার সময়, বা শেষবার আবার খোলার সময় */
    public function slaStart(Ticket $ticket): Carbon
    {
        return $ticket->events()->where('type', 'status')->where('new_value', 'open')->whereIn('old_value', ['resolved', 'closed'])
            ->latest('id')->first()?->created_at ?? $ticket->created_at;
    }

    public function alertKey(Ticket $ticket): string
    {
        return "ticket.sla.{$ticket->id}";
    }

    private function slaMessage(Ticket $ticket): string
    {
        $who = $ticket->customer
            ? "{$ticket->customer->code} {$ticket->customer->name}".(($place = $ticket->customer->area?->name) ? " ({$place})" : '')
            : ($ticket->area?->name ?? $ticket->zone?->name ?? 'কাস্টমার ছাড়া');
        $assignee = $ticket->assignee?->name ?? 'কাউকে দেওয়া হয়নি';

        return "টিকেট {$ticket->number} এর সময় পার হয়েছে: {$ticket->subject} — {$who}; দায়িত্বে: {$assignee}";
    }

    private function service(?Customer $customer, mixed $serviceId)
    {
        if (! $customer) {
            return null;
        }
        if ($serviceId) {
            return $customer->services()->find($serviceId)
                ?? throw ValidationException::withMessages(['customer_service_id' => 'এই কানেকশন এই কাস্টমারের নয়']);
        }
        $services = $customer->services()->limit(2)->get();

        return $services->count() === 1 ? $services->first() : null; // একটাই কানেকশন হলে সেটাই
    }

    private function category(mixed $id): ?TicketCategory
    {
        if (! $id) {
            return null;
        }

        return TicketCategory::where('is_active', true)->find($id)
            ?? throw ValidationException::withMessages(['category_id' => 'এই ধরন চালু নেই']);
    }

    /** কাস্টমার ছাড়া টিকেট (যেমন পুরো এলাকায় লাইন নেই): এলাকা → জোন → ব্রাঞ্চ */
    private function location(array $data, ?User $by): array
    {
        $area = empty($data['area_id']) ? null : Area::find($data['area_id']);
        $zone = $area ? Zone::find($area->zone_id) : (empty($data['zone_id']) ? null : Zone::find($data['zone_id']));
        if ((! empty($data['area_id']) && ! $area) || (! empty($data['zone_id']) && (! $zone || $zone->id != $data['zone_id']))) {
            throw ValidationException::withMessages(['zone_id' => 'জোন/এলাকা মিলছে না']);
        }
        $branchId = $zone?->branch_id ?? ($data['branch_id'] ?? null) ?? $by?->branch_id;
        if ($by && ! $by->seesBranch($branchId)) {
            throw ValidationException::withMessages(['branch_id' => 'এই ব্রাঞ্চে টিকেট খোলার অনুমতি নেই']);
        }
        if ($by?->locationScope() && (! $zone || ! $by->allowsLocation($zone->id, $area?->id))) {
            throw ValidationException::withMessages(['zone_id' => 'আপনার সীমার ভেতরের জোন/এলাকা দিন']);
        }

        return ['branch_id' => $branchId, 'zone_id' => $zone?->id, 'area_id' => $area?->id, 'reseller_id' => null];
    }

    /** @param UploadedFile[] $files */
    private function storeFiles(Ticket $ticket, ?TicketComment $comment, array $files, ?User $by): void
    {
        foreach ($files as $file) {
            $path = "tickets/{$ticket->id}/".Str::uuid().'.bin';
            Storage::disk('local')->put($path, Crypt::encryptString($file->get()));
            $ticket->attachments()->create([
                'comment_id' => $comment?->id,
                'name' => mb_substr($file->getClientOriginalName() ?: 'photo.jpg', 0, 200),
                'path' => $path,
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
                'uploaded_by' => $by?->id,
            ]);
        }
    }

    private function event(Ticket $ticket, string $type, ?User $by, ?string $old = null, ?string $new = null, ?string $note = null, ?Customer $customer = null): void
    {
        $ticket->events()->create([
            'type' => $type,
            'user_id' => $by?->id,
            'customer_id' => $customer?->id,
            'old_value' => $old === null ? null : mb_substr($old, 0, 100),
            'new_value' => $new === null ? null : mb_substr($new, 0, 100),
            'note' => ($note = trim((string) $note)) === '' ? null : mb_substr($note, 0, 1000),
        ]);
    }
}
