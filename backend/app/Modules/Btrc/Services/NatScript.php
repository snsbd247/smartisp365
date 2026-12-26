<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Models\NatPlan;
use App\Modules\Btrc\Support\Ip;

/**
 * নির্দিষ্ট পোর্টের NAT এর MikroTik স্ক্রিপ্ট। Firewall আমরা নিজে বদলাই না; এডমিন দেখে চালান।
 * প্রতি ৩২ জনের আলাদা chain, যাতে প্রতিটা প্যাকেটকে হাজার হাজার নিয়ম পেরোতে না হয়।
 */
final class NatScript
{
    private const GROUP = 32;

    public static function add(NatPlan $plan): string
    {
        $chain = self::chain($plan);
        $out = $plan->out_interface ? ' out-interface="'.str_replace(['"', '\\', '$'], '', $plan->out_interface).'"' : '';
        $count = min($plan->users(), $plan->capacity());
        $first = Ip::toInt($plan->private_from);
        $lines = [self::remove($plan), '/ip firewall nat'];
        for ($g = 0; $g * self::GROUP < $count; $g++) {
            $from = $g * self::GROUP;
            $to = min($from + self::GROUP, $count) - 1;
            $lines[] = "add chain={$chain} src-address=".long2ip($first + $from).'-'.long2ip($first + $to)." action=jump jump-target={$chain}-{$g}";
            for ($i = $from; $i <= $to; $i++) {
                $b = $plan->block($i);
                $nat = "src-address={$b['private']} action=src-nat to-addresses={$b['public']}";
                foreach (['tcp', 'udp'] as $proto) {
                    $lines[] = "add chain={$chain}-{$g} protocol={$proto} {$nat} to-ports={$b['from']}-{$b['to']}";
                }
                $lines[] = "add chain={$chain}-{$g} {$nat}"; // ping ইত্যাদি, যেগুলোর পোর্ট নেই
            }
        }
        // সবার শেষে, যাতে সব নিয়ম বসার আগে কারও ট্রাফিক এখানে না ঢোকে
        $lines[] = "add chain=srcnat src-address={$plan->private_from}-".long2ip($first + $count - 1)."{$out} action=jump jump-target={$chain} place-before=0 comment=\"sisp: {$chain}\"";

        return implode("\n", $lines)."\n";
    }

    public static function remove(NatPlan $plan): string
    {
        $chain = self::chain($plan);

        return "/ip firewall nat remove [find where jump-target=\"{$chain}\"]\n/ip firewall nat remove [find where chain~\"^{$chain}(-|\\\$)\"]";
    }

    private static function chain(NatPlan $plan): string
    {
        return "sisp-nat{$plan->id}";
    }
}
