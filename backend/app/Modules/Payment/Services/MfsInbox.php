<?php

namespace App\Modules\Payment\Services;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Payment\Models\MfsDevice;
use App\Modules\Payment\Models\MfsMessage;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * পার্সোনাল bKash/Nagad/Rocket নম্বরের "টাকা এসেছে" SMS (architecture.md §৭খ):
 * Android ফোনের SMS forwarder → receive() → পড়া (parse) → কাস্টমার মেলানো → অফিস অনুমোদন দিলে পেমেন্ট।
 * একই TrxID দুবার জমা হয় না।
 */
class MfsInbox
{
    public const WALLETS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'upay' => 'Upay'];

    /** অফিশিয়াল SMS এর প্রেরক — অন্য নম্বর থেকে এলে সন্দেহজনক (নিজে অনুমোদন হয় না) */
    private const SENDERS = ['bkash' => '/^bkash$/i', 'nagad' => '/^nagad$/i', 'rocket' => '/^(16216|rocket)$/i', 'upay' => '/^upay$/i'];

    public function __construct(private BillingService $billing) {}

    /**
     * SMS থেকে টাকা আসার তথ্য বের করা। টাকা আসার SMS না হলে (OTP, বিজ্ঞাপন, ক্যাশ আউট ...) null।
     *
     * @return array{wallet: ?string, kind: string, amount: float, from_number: ?string, trx_id: string, reference: ?string}|null
     */
    public static function parse(string $text, ?string $sender = null): ?array
    {
        $flat = trim((string) preg_replace('/\s+/u', ' ', $text));
        $kind = match (true) {
            (bool) preg_match('/\b(you have received|money received|received tk|received from)\b|\btk\s?[\d,.]+\s+received\b/i', $flat) => 'received',
            (bool) preg_match('/\bcash\s?in\b/i', $flat) => 'cash_in',
            default => null,
        };
        if (! $kind) {
            return null;
        }
        // "Amount: Tk 500.00" থাকলে সেটা, না হলে প্রথম Tk (পরেরগুলো Fee ও Balance)
        if (! preg_match('/\bamount\s*:?\s*(?:tk|bdt|৳)\.?\s*([\d,]+(?:\.\d{1,2})?)/i', $flat, $amount)
            && ! preg_match('/(?:tk|bdt|৳)\.?\s*([\d,]+(?:\.\d{1,2})?)/i', $flat, $amount)) {
            return null;
        }
        if (! preg_match('/\b(?:trx\s?id|txn\s?id|transaction\s?id)\s*[:.]?\s*([A-Z0-9]{6,20})\b/i', $flat, $trx)) {
            return null;
        }
        preg_match('/\b(?:from|sender|a\/c)\s*[:.]?\s*(?:\+?88)?(01[3-9]\d{8})/i', $flat, $from);
        preg_match('/\bref(?:erence)?\s*[:.]?\s*(.+?)(?=\s*(?:\.\s|\bfee\b|\btrx\s?id\b|\btxn\s?id\b|\bbalance\b|$))/i', $flat, $ref);
        $reference = isset($ref[1]) ? trim($ref[1], " .:-\t") : null;
        if ($reference !== null && preg_match('/^(n\/?a|none|-)?$/i', $reference)) {
            $reference = null;
        }

        return [
            'wallet' => self::wallet($flat, $sender),
            'kind' => $kind,
            'amount' => (float) str_replace(',', '', $amount[1]),
            'from_number' => $from[1] ?? null,
            'trx_id' => strtoupper($trx[1]),
            'reference' => $reference !== null ? mb_substr($reference, 0, 100) : null,
        ];
    }

    /** কোন ওয়ালেট: প্রেরক দেখে, না হলে লেখার ধরন দেখে */
    public static function wallet(string $text, ?string $sender): ?string
    {
        $sender = trim((string) $sender);
        foreach (self::SENDERS as $wallet => $pattern) {
            if (preg_match($pattern, $sender)) {
                return $wallet;
            }
        }

        return match (true) {
            (bool) preg_match('/\bbkash\b/i', $text) => 'bkash',
            (bool) preg_match('/\bnagad\b/i', $text) => 'nagad',
            (bool) preg_match('/\b(rocket|dbbl)\b/i', $text) => 'rocket',
            (bool) preg_match('/\bupay\b/i', $text) => 'upay',
            (bool) preg_match('/\bTxnId\s*:/', $text) && (bool) preg_match('/\bA\/C\s*:/i', $text) => 'rocket',
            (bool) preg_match('/\bTxnID\b/', $text) && (bool) preg_match('/\bSender\s*:/i', $text) => 'nagad',
            (bool) preg_match('/\bTrxID\b/', $text) => 'bkash',
            default => null,
        };
    }

    /** প্রেরক কি অফিশিয়াল? (প্রেরক না জানা থাকলেও ঠিক ধরা হয়, যেমন SMS টেস্টারে) */
    public static function trustedSender(?string $sender, ?string $wallet): bool
    {
        $sender = trim((string) $sender);
        if ($sender === '') {
            return true;
        }

        return $wallet !== null && (bool) preg_match(self::SENDERS[$wallet] ?? '/^$/', $sender);
    }

    /**
     * কাস্টমার খোঁজা: Ref এ কাস্টমার আইডি বা মোবাইল, না হলে যে নম্বর থেকে টাকা এসেছে সেই মোবাইলের একমাত্র কাস্টমার।
     *
     * @return array{0: ?Customer, 1: ?string}
     */
    public static function match(?string $reference, ?string $fromNumber): array
    {
        foreach (array_slice(preg_split('/[^A-Za-z0-9-]+/', (string) $reference, -1, PREG_SPLIT_NO_EMPTY), 0, 4) as $token) {
            // "123" লিখলে 000123 ও ধরা হয় (১–২ অঙ্ক নয়, ভুল কাস্টমারে মিলে যেতে পারে)
            $padded = ctype_digit($token) && strlen($token) >= 3 && strlen($token) < 6 ? str_pad($token, 6, '0', STR_PAD_LEFT) : $token;
            $codes = array_unique([$token, strtoupper($token), $padded]);
            if ($customer = Customer::whereIn('code', $codes)->first()) {
                return [$customer, 'reference'];
            }
            if (($mobile = SmsService::normalize($token)) && ($customer = self::byMobile($mobile))) {
                return [$customer, 'reference'];
            }
        }
        if ($fromNumber && ($mobile = SmsService::normalize($fromNumber)) && ($customer = self::byMobile($mobile))) {
            return [$customer, 'mobile'];
        }

        return [null, null];
    }

    /** এই মোবাইলে ঠিক একজন কাস্টমার থাকলে সে (একাধিক হলে অফিস বেছে নেবে) */
    private static function byMobile(string $mobile): ?Customer
    {
        $local = substr($mobile, 2);
        $found = Customer::whereIn('mobile', [$local, $mobile, '+'.$mobile])->whereNotIn('status', Customer::NOT_MONTHLY)->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    /** ফোন থেকে আসা একটা SMS জমা — একই TrxID আবার এলে আগেরটাই ফেরত */
    public function receive(?MfsDevice $device, ?string $sender, string $text, ?CarbonInterface $receivedAt = null): MfsMessage
    {
        $sender = $sender !== null ? mb_substr(trim($sender), 0, 50) : null;
        $receivedAt = $receivedAt && $receivedAt->lte(now()->addMinutes(5)) && $receivedAt->gte(now()->subDays(30)) ? $receivedAt : now();
        $device?->forceFill(['last_seen_at' => now()])->saveQuietly();
        $base = ['mfs_device_id' => $device?->id, 'sender' => $sender, 'raw_text' => mb_substr($text, 0, 2000), 'received_at' => $receivedAt];

        $parsed = self::parse($text, $sender);
        if (! $parsed || ! $parsed['wallet']) {
            return MfsMessage::create($base + ['status' => 'ignored', 'wallet' => $parsed['wallet'] ?? null, 'note' => $parsed ? 'কোন ওয়ালেট বোঝা যায়নি' : null]);
        }
        $existing = MfsMessage::where('wallet', $parsed['wallet'])->where('trx_id', $parsed['trx_id'])->first();
        if ($existing) {
            return $existing;
        }

        $trusted = self::trustedSender($sender, $parsed['wallet']);
        [$customer, $by] = self::match($parsed['reference'], $parsed['from_number']);
        $paid = Payment::withoutGlobalScopes()->where('method', $parsed['wallet'])->where('reference', $parsed['trx_id'])->where('status', 'verified')->exists();
        $status = $paid ? 'duplicate' : ($customer ? 'matched' : 'new');
        $note = match (true) {
            $paid => 'এই TrxID দিয়ে আগেই পেমেন্ট নেওয়া হয়েছে',
            ! $trusted => "সন্দেহজনক: অফিশিয়াল নম্বর থেকে আসেনি ({$sender})",
            default => null,
        };
        try {
            $message = MfsMessage::create($base + array_intersect_key($parsed, array_flip(['wallet', 'kind', 'amount', 'from_number', 'trx_id', 'reference']))
                + ['customer_id' => $customer?->id, 'match_by' => $by, 'status' => $status, 'note' => $note]);
        } catch (UniqueConstraintViolationException) {
            return MfsMessage::where('wallet', $parsed['wallet'])->where('trx_id', $parsed['trx_id'])->firstOrFail(); // একই সময়ে দুবার এলে
        }

        // প্রেরক না জানালে (কিছু অ্যাপ পাঠায় না) যে কেউ bKash সেজে SMS দিতে পারে, তাই তখন অফিস দেখে অনুমোদন করে
        if ($status === 'matched' && $by === 'reference' && $trusted && $sender && GatewaySettings::get('inbox_auto_approve')) {
            $this->approve($message, $customer, null);
        }

        return $message->refresh();
    }

    /** অনুমোদন → কাস্টমারের পেমেন্ট (তারিখ = SMS আসার সময়) */
    public function approve(MfsMessage $message, Customer $customer, ?User $by): MfsMessage
    {
        return DB::transaction(function () use ($message, $customer, $by) {
            $message = MfsMessage::lockForUpdate()->findOrFail($message->id);
            if (! in_array($message->status, MfsMessage::OPEN, true)) {
                throw new ConflictHttpException('এই SMS আগেই মিটে গেছে');
            }
            if (! $message->trx_id || ! $message->amount || ! $message->wallet) {
                throw new ConflictHttpException('এই SMS থেকে টাকার তথ্য পাওয়া যায়নি');
            }
            if (Payment::withoutGlobalScopes()->where('method', $message->wallet)->where('reference', $message->trx_id)->where('status', 'verified')->exists()) {
                $message->update(['status' => 'duplicate', 'note' => 'এই TrxID দিয়ে আগেই পেমেন্ট নেওয়া হয়েছে', 'handled_by' => $by?->id, 'handled_at' => now()]);
                throw new ConflictHttpException('এই TrxID দিয়ে আগেই পেমেন্ট নেওয়া হয়েছে');
            }
            $label = self::WALLETS[$message->wallet] ?? $message->wallet;
            $payment = $this->billing->pay($customer, $message->amount, $message->wallet, $by?->id, $message->received_at, $message->trx_id,
                "পার্সোনাল {$label} ইনবক্স".($message->from_number ? " ({$message->from_number})" : '').($by ? '' : ' — নিজে অনুমোদন'));
            $message->update([
                'status' => 'approved', 'customer_id' => $customer->id, 'payment_id' => $payment->id,
                'match_by' => (int) $message->customer_id === $customer->id ? $message->match_by : 'manual',
                'handled_by' => $by?->id, 'handled_at' => now(),
            ]);

            return $message;
        });
    }

    public function reject(MfsMessage $message, string $note, User $by): MfsMessage
    {
        return DB::transaction(function () use ($message, $note, $by) {
            $message = MfsMessage::lockForUpdate()->findOrFail($message->id);
            if (! in_array($message->status, MfsMessage::OPEN, true)) {
                throw new ConflictHttpException('এই SMS আগেই মিটে গেছে');
            }
            $message->update(['status' => 'rejected', 'note' => mb_substr($note, 0, 500), 'handled_by' => $by->id, 'handled_at' => now()]);

            return $message;
        });
    }
}
