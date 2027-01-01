<?php

namespace App\Modules\Olt\Services;

use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\Cli\CliConnector;
use App\Modules\Olt\Services\Cli\CliException;
use App\Modules\Olt\Support\OnuCommands;

/**
 * ONU authorize / deregister / VLAN: OLT এর কমান্ড লাইনে (Telnet) কমান্ড পাঠানো।
 * SNMP দিয়ে এগুলো হয় না (architecture.md §৭ ড)। পাঠানোর আগে কমান্ডগুলো দেখে নেওয়া যায়।
 */
class OnuCli
{
    /** লগিন ও প্রতিটা কমান্ডের পরে যা দেখে বোঝা যায় OLT আবার অপেক্ষা করছে */
    private const PROMPTS = ['#', '>'];

    public function __construct(private CliConnector $connector) {}

    /** এই কাজের জন্য পাঠানোর মতো কমান্ড (ঘর বসানো শেষ) */
    public static function commands(NetworkDevice $device, string $action, array $values): array
    {
        $lines = OnuCommands::resolve($device->profile, $device->cli_commands, $action);

        return OnuCommands::render($lines, $values, str_contains((string) $device->profile, 'gpon'));
    }

    /** পাঠানো যাবে কি না; না গেলে কারণ (বাংলায়), গেলে null */
    public static function check(NetworkDevice $device, string $action, array $values): ?string
    {
        if ($device->type !== 'olt' || ! $device->is_active) {
            return 'OLT নিষ্ক্রিয়';
        }
        $cli = $device->cli ?? [];
        if (empty($cli['user']) || empty($cli['password'])) {
            return 'OLT এর কমান্ড লাইনের (Telnet) ইউজার ও পাসওয়ার্ড দেওয়া নেই। ডিভাইস এডিট করে দিন।';
        }
        $lines = OnuCommands::resolve($device->profile, $device->cli_commands, $action);
        if ($lines === []) {
            return 'এই ব্র্যান্ডের জন্য কমান্ড বসানো নেই। ডিভাইস এডিট করে নিজের কমান্ড লিখুন।';
        }
        $missing = self::missing($lines, $values);

        return $missing === [] ? null : 'এই ঘরগুলো পূরণ করুন: '.implode(', ', $missing);
    }

    /** কমান্ডে যে ঘরগুলো আছে অথচ মান দেওয়া হয়নি */
    public static function missing(array $lines, array $values): array
    {
        preg_match_all('/\{([a-z_]+)\}/', implode("\n", $lines), $m);
        $needed = array_unique(array_diff($m[1], ['pon_if']));

        return array_values(array_filter($needed, fn ($key) => OnuCommands::safe($values[$key] ?? null) === ''));
    }

    /**
     * কমান্ডগুলো পাঠায়, আর OLT যা লিখেছে তা (transcript) ফেরত দেয়।
     *
     * @throws CliException
     */
    public function run(NetworkDevice $device, array $commands, int $timeout = 15): string
    {
        $cli = $device->cli ?? [];
        $session = $this->connector->open($device, $timeout);
        try {
            $log = $session->until(['login:', 'username:', 'user name:', 'password:'], $timeout);
            if (mb_stripos($log, 'password:') === false) {
                $session->send((string) $cli['user']);
                $log .= $session->until(['password:'], $timeout);
            }
            $session->send((string) $cli['password']);
            $log .= $session->until(self::PROMPTS, $timeout);
            if (preg_match('/(fail|incorrect|denied|invalid)/i', $log)) {
                throw new CliException('OLT এর কমান্ড লাইনে লগিন হয়নি — ইউজার বা পাসওয়ার্ড মিলছে না');
            }
            foreach ($commands as $command) {
                $session->send($command);
                $answer = $session->until([...self::PROMPTS, 'password:'], $timeout);
                if (mb_stripos($answer, 'password:') !== false && ! empty($cli['enable'])) { // enable এর আলাদা পাসওয়ার্ড
                    $session->send((string) $cli['enable']);
                    $answer .= $session->until(self::PROMPTS, $timeout);
                }
                $log .= "\n".$command."\n".$answer;
            }
        } finally {
            $session->close();
        }

        return mb_substr(mb_scrub($log), -4000);
    }

    /** OLT কমান্ড নেয়নি এমন কিছু লিখেছে কি না */
    public static function rejected(string $transcript): ?string
    {
        foreach (explode("\n", $transcript) as $line) {
            if (preg_match('/(%\s*\w|invalid input|unknown command|incomplete command|error:|command not found)/i', $line)) {
                return trim(mb_substr($line, 0, 200));
            }
        }

        return null;
    }
}
