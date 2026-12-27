<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\Translator;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/**
 * ব্রাউজার যে ভাষা চায় (`X-Lang: bn|en`, frontend/src/api/client.js) সার্ভারের লেখা সেই ভাষায় পাঠায়।
 * হেডার না থাকলে (বাইরের API, ফোনের অ্যাপ, রাউটার) কিছুই বদলায় না।
 */
class Localize
{
    /** মানুষের লেখা বা ফর্মে সম্পাদনার জন্য দেখানো লেখা: হুবহু যায় */
    private const VERBATIM = ['body', 'template', 'content', 'html', 'script', 'address', 'company', 'tagline', 'slogan', 'variables', 'sample', 'text', 'slug'];

    /** নাম: শুধু সফটওয়্যারের সাথে আসা নামগুলো বদলায় */
    private const NAMES = ['name', 'title'];

    /** এখানে name/title ও সফটওয়্যারের নিজের লেখা ("মোট আয়", "টিকেট TK000001 আপনাকে দেওয়া হয়েছে") */
    private const SYSTEM_TITLES = ['api/*/reports*', 'api/*/notifications*', 'api/*/service-requests*', 'api/*/approvals*', 'api/*/work-orders*', 'api/*/dashboard*', 'api/*/health*', 'api/*/trash*', 'api/*/alerts*'];

    public function handle(Request $request, Closure $next): Response
    {
        $lang = self::lang($request);
        if ($lang === 'en' && $request->isJson()) {
            $request->json()->replace(self::restore($request->json()->all()));
        }

        $response = $next($request);

        if ($lang && $response instanceof JsonResponse) {
            $to = Translator::for($lang);
            $body = $response->getData();
            $titles = $request->is(...self::SYSTEM_TITLES);
            foreach (is_object($body) ? $body : [] as $part => $value) {
                // message ও errors পুরোটাই সার্ভারের লেখা; errors এর key ঘরের নাম (`name`), তাই আলাদা
                $body->$part = $part === 'data' ? self::data($value, $to, $titles) : self::all($value, $to);
            }
            $response->setData($body);
        }

        return $response;
    }

    public static function lang(Request $request): ?string
    {
        $lang = $request->header('X-Lang') ?: $request->query('lang');

        return in_array($lang, ['bn', 'en'], true) ? $lang : null;
    }

    private static function restore(array $input): array
    {
        array_walk_recursive($input, function (&$v) {
            $v = is_string($v) ? Translator::original($v) : $v;
        });

        return $input;
    }

    private static function all(mixed $value, Translator $to): mixed
    {
        if (is_string($value)) {
            return $to->text($value);
        }

        return self::each($value, fn ($v) => self::all($v, $to));
    }

    private static function data(mixed $value, Translator $to, bool $titles, string $key = ''): mixed
    {
        if (in_array($key, self::VERBATIM, true)) {
            return $value;
        }
        if (is_string($value)) {
            $isName = in_array($key, self::NAMES, true) || str_ends_with($key, '_name');

            return $isName && ! $titles ? $to->name($value) : $to->text($value);
        }

        return self::each($value, fn ($v, $k) => self::data($v, $to, $titles, is_string($k) ? $k : $key));
    }

    /** stdClass হিসেবে হাঁটা হয়, যাতে খালি {} কখনো [] না হয় */
    private static function each(mixed $value, Closure $do): mixed
    {
        if (is_array($value)) {
            return array_map($do, $value, array_keys($value));
        }
        if ($value instanceof stdClass) {
            foreach ($value as $k => $v) {
                $value->$k = $do($v, $k);
            }
        }

        return $value;
    }
}
