<?php

namespace App\Modules\Network\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Support\NetworkSettings;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * রাউটারের Hotspot পেজ (Resources/hotspot): লগিন, কানেক্ট হয়েছে, সময় বাকি, লগআউট, ভুল ও ভুলের বার্তা।
 * $(…) গুলো RouterOS এর নিজের ভেরিয়েবল, রাউটার বসায়; {…} এখানে বসে। md5.js, redirect.html এর মতো বাকিগুলো RouterOS নিজে বানায়।
 */
final class HotspotPages
{
    public const PAGES = ['login.html', 'alogin.html', 'status.html', 'logout.html', 'error.html'];

    private const LOGO_WIDTH = 420; // রাউটারের জায়গা কম

    /** @return array<string, string> ফাইলের নাম => লেখা */
    public static function files(Router $router, string $base): array
    {
        $dir = __DIR__.'/../Resources/hotspot';
        $read = fn (string $file) => str_replace("\r\n", "\n", file_get_contents("{$dir}/{$file}"));
        $company = Setting::group('company');
        $name = e(($company['name'] ?? '') ?: config('app.name'));
        $hotline = ($company['hotline'] ?? '') ?: ($company['phone'] ?? '');
        [$logoFile, $logo] = self::logo($company['logo_path'] ?? null);
        $url = RouterScripts::url($base);

        $values = [
            '{css}' => $read('style.css'),
            '{name}' => $name,
            '{logo}' => $logoFile ? "<img class=\"logo\" src=\"{$logoFile}\" alt=\"{$name}\">" : '<div class="name"><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#1565c0" stroke-width="2" stroke-linecap="round"><path d="M2 9a15 15 0 0 1 20 0M5.5 12.8a10 10 0 0 1 13 0M9 16.5a5 5 0 0 1 6 0"/><circle cx="12" cy="20" r=".6" fill="#1565c0"/></svg>'.$name.'</div>',
            '{hotline}' => $hotline ? '<a class="tel" href="tel:'.e(preg_replace('/[^0-9+]/', '', $hotline)).'">সাহায্য লাগলে: <b>'.e($hotline).'</b></a>' : '',
            '{shop}' => NetworkSettings::get('voucher_online')
                ? "<div class=\"or\">কোড নেই?</div>\n<a class=\"btn alt\" href=\"{$url}/hotspot?router={$router->id}&amp;login=http://$(server-address)/login\">অনলাইনে কোড কিনুন</a>" : '',
        ];
        $files = [];
        foreach (self::PAGES as $page) {
            $files[$page] = strtr($read('_head.html').$read($page).$read('_foot.html'), $values);
        }
        $files['errors.txt'] = $read('errors.txt');

        return $files + ($logoFile ? [$logoFile => $logo] : []);
    }

    /** সব ফাইল এক ZIP এ; @return string ZIP এর ভেতরের লেখা */
    public static function zip(Router $router, string $base): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hs');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP বানানো যায়নি');
        }
        foreach (self::files($router, $base) as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }

    /** @return array{0: ?string, 1: ?string} লোগো বড় হলে ছোট করা */
    private static function logo(?string $path): array
    {
        $disk = Storage::disk('local');
        if (! $path || ! $disk->exists($path)) {
            return [null, null];
        }
        $data = $disk->get($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($data) : false;
        if ($image && (imagesx($image) > self::LOGO_WIDTH || strlen($data) > 60 * 1024 || $extension === 'webp')) {
            $width = min(self::LOGO_WIDTH, imagesx($image));
            $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
            $small = imagecreatetruecolor($width, $height);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
            ob_start();
            imagepng($small, null, 9);
            [$data, $extension] = [ob_get_clean(), 'png'];
        }

        return ["logo.{$extension}", $data];
    }
}
