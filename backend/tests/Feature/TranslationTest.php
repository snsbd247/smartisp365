<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Translator;
use App\Modules\Core\Support\Xlsx;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\BengaliLiterals;
use Tests\TestCase;

/** ভাষা English হলে কোনো বাংলা না, বাংলা হলে কোনো ইংরেজি না (architecture.md §৫ক) */
class TranslationTest extends TestCase
{
    use RefreshDatabase;

    /** ব্রাউজারের পর্দায় বার্তা হিসেবে যায় না: রাউটারের ফাইল, SMS পড়ার নিয়ম, ওয়েবসাইট বানানো না থাকলে দেখানো লেখা */
    private const NOT_MESSAGES = '~<a class=|<div class=|<!DOCTYPE|^/|^#|^Frontend build|%\.1f|^(রহিম উদ্দিন|করিম উদ্দিন|বাড়ি ১২, রোড ৫|উত্তরা|সেক্টর ১০)$~u';

    public function test_every_bengali_message_in_the_code_has_an_english_one(): void
    {
        $english = require lang_path('en/text.php');
        $names = require lang_path('en/names.php');
        $missing = array_filter(
            BengaliLiterals::in(app_path()),
            fn ($text) => ! isset($english[$text]) && ! isset($names[$text]) && ! preg_match(self::NOT_MESSAGES, $text),
            ARRAY_FILTER_USE_KEY,
        );
        $this->assertSame([], $missing, 'lang/en/text.php এ এগুলোর ইংরেজি যোগ করুন');

        foreach ($english + $names as $bn => $en) {
            $this->assertFalse(Translator::hasBengali($en), "ইংরেজিতে বাংলা রয়ে গেছে: {$en}");
            preg_match_all('/\{\w+\}/', $bn, $in);
            preg_match_all('/\{\w+\}/', $en, $out);
            $this->assertSame([], array_diff($out[0], $in[0]), $bn);
        }
        $this->assertSame(count($names), count(array_unique($names)), 'দুটো নামের একই ইংরেজি হলে সংরক্ষণের সময় কোনটা বোঝা যাবে না');
    }

    public function test_every_validation_message_and_field_name_has_an_english_one(): void
    {
        $rules = require lang_path('bn/validation.php');
        $names = $rules['attributes'];
        unset($rules['attributes']);
        $en = Translator::for('en');
        foreach (collect($rules)->flatten()->unique() as $message) {
            $text = str_replace([':attribute', ':other', ':date', ':values', ':min', ':max', ':size', ':digits', ':value'], ['নাম', 'মোবাইল নম্বর', '01-01-2026', 'jpg, png', '2', '5', '3', '3', '4'], $message);
            $this->assertFalse(Translator::hasBengali($en->text($text)), $en->text($text));
        }
        foreach ($names as $name) {
            $this->assertFalse(Translator::hasBengali($en->text($name)), $name);
        }
    }

    public function test_the_chosen_language_reaches_messages_names_and_files(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['branch_id' => null]);
        $admin->syncRoles('super_admin');
        $this->actingAs($admin);
        $api = '/api/v1/studio';

        // হেডার ছাড়া আগের মতোই
        $this->postJson("$api/packages", [])->assertStatus(422)->assertJsonPath('errors.name.0', 'নাম দিন');
        $this->withHeader('X-Lang', 'en')->postJson("$api/packages", [])->assertJsonPath('errors.name.0', 'Name is required');

        $chart = $this->withHeader('X-Lang', 'en')->getJson("$api/accounts/chart")->assertOk()->getContent();
        $this->assertStringContainsString('Office rent', $chart);
        $this->assertFalse(Translator::hasBengali(json_encode(json_decode($chart), JSON_UNESCAPED_UNICODE)));

        // কোডের ঘরের নাম (purchase_order_id) পর্দায় আসে না
        $toggle = $this->withHeader('X-Lang', 'bn')->putJson("$api/toggle/packages/1", [])->json('message');
        $this->assertSame('চালু / বন্ধ দিন', $toggle);

        // Excel ও একই ভাষায়, মানুষের লেখা যেমন ছিল
        request()->headers->set('X-Lang', 'en');
        $reader = new Reader;
        $reader->open(Xlsx::download('x.xlsx', ['কাস্টমার', 'মাসিক বিল'], [['রহিম উদ্দিন', 500]])->getFile()->getPathname());
        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = array_map(fn ($row) => $row->toArray(), iterator_to_array($sheet->getRowIterator(), false));
        }
        $reader->close();
        $this->assertSame([['Customer', 'Monthly bill'], ['রহিম উদ্দিন', 500]], $rows);
    }

    public function test_what_people_typed_is_never_changed(): void
    {
        foreach (['en', 'bn'] as $lang) {
            $to = Translator::for($lang);
            foreach (['রহিম উদ্দিন', 'বাড়ি ১২, রোড ৫, উত্তরা', 'ভাড়া দিতে দেরি ৩ দিন', 'WiFi মাস্টার রহিম'] as $typed) {
                $this->assertSame($typed, $to->text($typed), $lang);
            }
            $this->assertSame('মাসিক বিল', $to->name('মাসিক বিল'), 'নামের ঘরে শুধু নামের তালিকা');
        }
        // English পর্দায় নাম সংরক্ষণ করলে ডাটাবেসে আবার বাংলা
        $this->assertSame('অফিস ভাড়া', Translator::original('Office rent'));
        $this->assertSame('My own head', Translator::original('My own head'));
    }

    public function test_bill_periods_and_deposits_on_paper_are_fully_english(): void
    {
        $en = Translator::for('en');
        $this->assertSame('হোম ২০ Mbps (02-01-2027 to 01-02-2027)', $en->text('হোম ২০ Mbps (02-01-2027 থেকে 01-02-2027)'));
        $this->assertSame('হোম ১০ Mbps (29-12-2026 to 28-01-2027), Device rent — রাউটার 300 Mbps', $en->text('হোম ১০ Mbps (29-12-2026 থেকে 28-01-2027), ডিভাইস ভাড়া — রাউটার 300 Mbps'));
        $this->assertSame('Deposit SET-2612-000032 from আলমগীর হোসেন', $en->text('আলমগীর হোসেন এর জমা SET-2612-000032'));
        // মানুষের লেখা একই ছাঁচের হলেও বদলায় না
        $this->assertSame('রহিম ভাই এর জমা কাল দেব', $en->text('রহিম ভাই এর জমা কাল দেব'));
    }

    public function test_bangla_screens_use_bangla_letters_and_digits(): void
    {
        $bn = Translator::for('bn');
        $this->assertSame('এসএমএস পাঠানো হয়েছে', $bn->text('SMS পাঠানো হয়েছে'));
        $this->assertSame('পেমেন্ট নেওয়া হয়েছে, রসিদ RCP-2612-000001', $bn->text('পেমেন্ট নেওয়া হয়েছে, রসিদ RCP-2612-000001'));
        $this->assertSame('নাম ২ থেকে ৫ এর মধ্যে হতে হবে', $bn->text('নাম 2 থেকে 5 এর মধ্যে হতে হবে'));
        $this->assertSame('হাজিরা হয়েছে: সকাল ০৯:১৫', $bn->text('হাজিরা হয়েছে: 09:15 AM'));
    }
}
