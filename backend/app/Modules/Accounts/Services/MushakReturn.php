<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Support\Mushak;
use Illuminate\Support\Carbon;

/**
 * মূসক-৯.১ (দাখিলপত্র) — জাতীয় রাজস্ব বোর্ডের অফিসিয়াল ছক হুবহু: অংশ-১ থেকে অংশ-১০,
 * সারি (নোট) ১ থেকে ৬৪ পর্যন্ত, ফরমের ক্রমেই।
 *
 * আমরা আইএসপি — শুধু সেবা সরবরাহ; রপ্তানি, সম্পূরক শুল্ক, আমদানি বা মজুদ নেই। তাই
 * অপ্রযোজ্য সারিগুলো ছক থেকে বাদ যায় না, ০ হয়ে বসে থাকে (ফরমের সারি নম্বর ঠিক রাখতে)।
 *
 * ডেটার উৎস MushakReports: sales() = মূসক-৬.২ (বিক্রয়), purchases() = মূসক-৬.১ (ক্রয়)।
 * সারির লেখা সরকারি ফরমের ভাষা, তাই বাংলা literal — প্যানেলের ভাষা যা-ই হোক বদলায় না।
 */
final class MushakReturn
{
    /** আইএসপি এর ব্যবসার প্রকৃতি ও অর্থনৈতিক কার্যক্রম (অংশ-১) */
    private const BUSINESS_TYPE = 'সেবা';

    private const ECONOMIC_ACTIVITY = 'ইন্টারনেট সেবা প্রদানকারী (আইএসপি)';

    /** আদর্শ (প্রমিত) করহার; আইএসপি সাধারণত এর চেয়ে কম হারে — তখন সারি ৭ / ১৬ */
    private const STANDARD_RATE = 15.0;

    public function __construct(private readonly MushakReports $reports) {}

    /**
     * @param  string  $month  'YYYY-MM'
     */
    public function build(string $month): array
    {
        $supply = $this->supply($month);
        $input = $this->input($month);

        $part3 = $this->part3($supply);
        $part4 = $this->part4($input);

        $outputVat = $this->cell($part3, 9, 'vat');
        $rebate = $this->cell($part4, 24, 'vat');

        // অংশ-৫ / ৬: বৃদ্ধিকারী ও হ্রাসকারী সমন্বয় — আমাদের কোনো সমন্বয় ঘটনা নেই
        $part5 = $this->part5();
        $part6 = $this->part6();
        $increase = $this->cell($part5, 29, 'amount');
        $decrease = $this->cell($part6, 35, 'amount');

        // সারি ৫১: শেষ করমেয়াদের সমাপনী জের = গত মাসে যে রেয়াত বাকি থেকে গিয়েছিল
        $opening = $this->closing($this->previous($month));

        $net36 = round($outputVat - $rebate + $increase - $decrease, 2);
        $net37 = round($net36 - $opening, 2);

        $part7 = $this->part7($net36, $net37, $opening);
        $part8 = $this->part8(max($net37, 0.0));
        $part9 = $this->part9(max(-$net37, 0.0));

        return [
            'month' => $month,
            'seller' => Mushak::seller(),
            'part1' => $this->part1(),
            'part2' => $this->part2($month, $supply, $input),
            'part3' => $part3,
            'part4' => $part4,
            'part5' => $part5,
            'part6' => $part6,
            'part7' => $part7,
            'part8' => $part8,
            'part9' => $part9,
            'totals' => [
                'supply_value' => $this->cell($part3, 9, 'value'),
                'output_vat' => $outputVat,
                'input_value' => $this->cell($part4, 24, 'value'),
                'rebate' => $rebate,
                'opening' => $opening,
                'net' => $net36,
                'payable' => max($net37, 0.0),
                'closing' => max(-$net37, 0.0),
            ],
        ];
    }

    // ── অংশ-১ ও ২ ───────────────────────────────────────

    private function part1(): array
    {
        $seller = Mushak::seller();

        return [
            'title' => 'অংশ-১: করদাতার তথ্য',
            'rows' => [
                ['note' => 1, 'item' => 'ব্যবসায় সনাক্তকরণ সংখ্যা', 'text' => $seller['bin']],
                ['note' => 2, 'item' => 'করদাতার নাম', 'text' => $seller['name']],
                ['note' => 3, 'item' => 'করদাতার ঠিকানা', 'text' => $seller['address']],
                ['note' => 4, 'item' => 'ব্যবসার প্রকৃতি', 'text' => self::BUSINESS_TYPE],
                ['note' => 5, 'item' => 'অর্থনৈতিক কার্যক্রম এর প্রকৃতি', 'text' => self::ECONOMIC_ACTIVITY],
            ],
        ];
    }

    private function part2(string $month, array $supply, array $input): array
    {
        $start = $this->start($month);
        $active = array_sum(array_column($supply, 'value')) > 0 || array_sum(array_column($input, 'value')) > 0;

        return [
            'title' => 'অংশ-২: দাখিলপত্র জমার তথ্য',
            'rows' => [
                ['note' => 1, 'item' => 'কর মেয়াদ', 'text' => $start->format('m / Y')],
                ['note' => 2, 'item' => 'বিগত করমেয়াদে কোনো কার্যক্রম সম্পাদিত হইয়াছে কি?', 'text' => $active ? 'হ্যাঁ' : 'না', 'flag' => $active],
                ['note' => 3, 'item' => 'পেশের তারিখ', 'text' => $start->copy()->addMonthNoOverflow()->day(15)->format('d-m-Y')],
            ],
            'note' => "[যদি 'না' হয় তাহা হইলে অংশ-১, ২ এবং ১০ পূরণ করুন]",
        ];
    }

    // ── অংশ-৩: সরবরাহ প্রদান - প্রদেয় কর ─────────────────

    private function part3(array $supply): array
    {
        $zero = ['value' => 0.0, 'vat' => 0.0, 'sd' => 0.0];
        $rows = [
            ['note' => 1, 'group' => 'শূন্যহার বিশিষ্ট পণ্য/সেবা', 'item' => 'সরাসরি রপ্তানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 2, 'group' => 'শূন্যহার বিশিষ্ট পণ্য/সেবা', 'item' => 'প্রচ্ছন্ন রপ্তানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 3, 'group' => 'অব্যাহতিপ্রাপ্ত পণ্য/সেবা', 'item' => null, 'subform' => 'সাবফর্ম-ক'] + $supply['exempt'],
            ['note' => 4, 'group' => 'আদর্শ হারের পণ্য/সেবা', 'item' => null, 'subform' => 'সাবফর্ম-ক'] + $supply['standard'],
            ['note' => 5, 'group' => 'সর্বোচ্চ খুচরা মূল্যভিত্তিক পণ্য', 'item' => null, 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 6, 'group' => 'বিশেষ স্কীমভিত্তিক পণ্য/সেবা', 'item' => null, 'subform' => 'সাবফর্ম-গ'] + $zero,
            ['note' => 7, 'group' => 'আদর্শ করহার ব্যতীত ভিন্ন করহার ভিত্তিক পণ্য/সেবা', 'item' => null, 'subform' => 'সাবফর্ম-ক'] + $supply['other'],
            ['note' => 8, 'group' => 'খুচরা/পাইকারী ভিত্তিক সরবরাহ', 'item' => null, 'subform' => 'সাবফর্ম-খ'] + $zero,
        ];

        $rows[] = ['note' => 9, 'group' => 'মোট বিক্রয়মূল্য ও মোট প্রদেয় কর', 'item' => null, 'subform' => null, 'total' => true,
            'value' => $this->sum($rows, 'value'), 'vat' => $this->sum($rows, 'vat'), 'sd' => $this->sum($rows, 'sd')];

        return ['title' => 'অংশ-৩: সরবরাহ প্রদান - প্রদেয় কর', 'nature' => 'সরবরাহের প্রকৃতি', 'rows' => $rows];
    }

    // ── অংশ-৪: ক্রয় - উপকরণ কর ───────────────────────────

    private function part4(array $input): array
    {
        $zero = ['value' => 0.0, 'vat' => 0.0];
        $nonRebate = 'রেয়াতযোগ্য নয় এরূপ পণ্য/সেবা (স্থানীয় ক্রয়)';
        $nonRebate2 = 'রেয়াতযোগ্য নয় এরূপ পণ্য/সেবা (যেসকল করদাতা শুধুমাত্র অব্যাহতিপ্রাপ্ত/ প্রমিত হার ব্যতিত অন্যান্য হারের বিপরীতে পণ্য/সেবা বিক্রয় করেন)';

        $rows = [
            ['note' => 10, 'group' => 'শূন্যহার বিশিষ্ট পণ্য/সেবা', 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 11, 'group' => 'শূন্যহার বিশিষ্ট পণ্য/সেবা', 'item' => 'আমদানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 12, 'group' => 'অব্যাহতিপ্রাপ্ত পণ্য/সেবা', 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-ক'] + $input['exempt'],
            ['note' => 13, 'group' => 'অব্যাহতিপ্রাপ্ত পণ্য/সেবা', 'item' => 'আমদানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 14, 'group' => 'আদর্শ হারের পণ্য/সেবা', 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-ক'] + $input['standard'],
            ['note' => 15, 'group' => 'আদর্শ হারের পণ্য/সেবা', 'item' => 'আমদানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 16, 'group' => 'আদর্শ হার ব্যতিত অন্যান্য হারের পণ্য/সেবা', 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-ক'] + $input['other'],
            ['note' => 17, 'group' => 'আদর্শ হার ব্যতিত অন্যান্য হারের পণ্য/সেবা', 'item' => 'আমদানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 18, 'group' => 'বিশেষ স্কিমভিত্তিক পণ্য/সেবা', 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-গ'] + $zero,
            ['note' => 19, 'group' => 'সুনির্দিষ্ট কর', 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 20, 'group' => $nonRebate, 'item' => 'টার্ণওভার প্রতিষ্ঠান হইতে', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 21, 'group' => $nonRebate, 'item' => 'অনিবন্ধিত প্রতিষ্ঠান হইতে', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 22, 'group' => $nonRebate2, 'item' => 'স্থানীয় ক্রয়', 'subform' => 'সাবফর্ম-ক'] + $zero,
            ['note' => 23, 'group' => $nonRebate2, 'item' => 'আমদানি', 'subform' => 'সাবফর্ম-ক'] + $zero,
        ];

        // সারি ২৪: মোট উপকরণ কর রেয়াত — রেয়াতযোগ্য সারিগুলোর (১০-১৯) মূসক
        $rebate = round(array_sum(array_map(fn (array $row) => $row['note'] <= 19 ? $row['vat'] : 0.0, $rows)), 2);

        $rows[] = ['note' => 24, 'group' => 'মোট উপকরণ কর রেয়াত', 'item' => null, 'subform' => null, 'total' => true,
            'value' => $this->sum($rows, 'value'), 'vat' => $rebate];

        return ['title' => 'অংশ-৪: ক্রয় - উপকরণ কর', 'nature' => 'ক্রয়ের প্রকৃতি', 'rows' => $rows];
    }

    // ── অংশ-৫ ও ৬: সমন্বয় ───────────────────────────────

    private function part5(): array
    {
        $rows = [
            ['note' => 25, 'item' => 'সরবরাহ গ্রহীতা কর্তৃক উৎসে কর্তনের জন্য', 'amount' => 0.0, 'subform' => 'সাবফর্ম - ঘ'],
            ['note' => 26, 'item' => 'ব্যাংকিং চ্যানেলে মূল্য পরিশোধিত হয় নাই এমন সরবরাহের জন্য', 'amount' => 0.0, 'subform' => null],
            ['note' => 27, 'item' => 'ডেবিট নোটের জন্য', 'amount' => 0.0, 'subform' => null],
            ['note' => 28, 'item' => 'অন্যকোনো সমন্বয় ঘটনার জন্য (নিচে বর্ণনা করুন)', 'amount' => 0.0, 'subform' => null],
        ];
        $rows[] = ['note' => 29, 'item' => 'মোট বৃদ্ধিকারী সমন্বয়', 'amount' => $this->sum($rows, 'amount'), 'subform' => null, 'total' => true];

        return ['title' => 'অংশ-৫: বৃদ্ধিকারী সমন্বয় (মূল্য সংযোজন কর)', 'nature' => 'সমন্বয় ঘটনা', 'rows' => $rows];
    }

    private function part6(): array
    {
        $rows = [
            ['note' => 30, 'item' => 'প্রদত্ত সরবরাহ হইতে উৎসে কর্তনের জন্য', 'amount' => 0.0, 'subform' => 'সাবফর্ম - ঙ'],
            ['note' => 31, 'item' => 'আমদানি পর্যায়ে প্রদেয় অগ্রিম মূল্য সংযোজন কর', 'amount' => 0.0, 'subform' => 'সাবফর্ম - চ'],
            ['note' => 32, 'item' => 'রপ্তানিকৃত কাঁচামালের বিপরীতে প্রদেয় মূল্য সংযোজন কর', 'amount' => 0.0, 'subform' => null],
            ['note' => 33, 'item' => 'ক্রেডিট নোট ইস্যুর জন্য', 'amount' => 0.0, 'subform' => null],
            ['note' => 34, 'item' => 'অন্যকোনো সমন্বয় ঘটনার জন্য (নিচে বর্ণনা করুন)', 'amount' => 0.0, 'subform' => null],
        ];
        $rows[] = ['note' => 35, 'item' => 'মোট হ্রাসকারী সমন্বয়', 'amount' => $this->sum($rows, 'amount'), 'subform' => null, 'total' => true];

        return ['title' => 'অংশ-৬: হ্রাসকারী সমন্বয় (মূল্য সংযোজন কর)', 'nature' => 'সমন্বয় ঘটনা', 'rows' => $rows];
    }

    // ── অংশ-৭: নীট কর হিসাব ──────────────────────────────

    private function part7(float $net36, float $net37, float $opening): array
    {
        return [
            'title' => 'অংশ-৭: নীট কর হিসাব',
            'nature' => 'আইটেম',
            'rows' => [
                ['note' => 36, 'item' => 'বর্তমান করমেয়াদে প্রদেয় মোট মূসক (সমাপনী জের ব্যতীত) (৯খ-২৪খ+২৯-৩৫)', 'amount' => $net36],
                ['note' => 37, 'item' => 'সমাপনী জের এর সহিত সমন্বয়ের পর বর্তমান করমেয়াদে প্রদেয় মোট মূসক (৩৬-৫১)', 'amount' => $net37],
                ['note' => 38, 'item' => 'বর্তমান করমেয়াদে প্রদেয় মোট সম্পূরক শুল্ক (সমাপনী জের ব্যতীত) (৯গ+৪০-৪১-৪২)', 'amount' => 0.0],
                ['note' => 39, 'item' => 'সমাপনী জের এর সহিত সমন্বয়ের পর বর্তমান করমেয়াদে প্রদেয় মোট সম্পূরক শুল্ক (৩৮-৫২)', 'amount' => 0.0],
                ['note' => 40, 'item' => 'ডেবিট নোট ইস্যুর জন্য সমন্বয়কৃত সম্পূরক শুল্ক', 'amount' => 0.0],
                ['note' => 41, 'item' => 'ক্রেডিট নোট ইস্যুর জন্য সমন্বয়কৃত সম্পূরক শুল্ক', 'amount' => 0.0],
                ['note' => 42, 'item' => 'রপ্তানিকৃত কাঁচামালের বিপরীতে প্রদেয় সম্পূরক শুল্ক', 'amount' => 0.0],
                ['note' => 43, 'item' => 'অপরিশোধিত মূসকের জন্য সুদ', 'amount' => 0.0],
                ['note' => 44, 'item' => 'অপরিশোধিত সম্পূরক শুল্ক এর জন্য সুদ', 'amount' => 0.0],
                ['note' => 45, 'item' => 'অর্থদন্ড ও জরিমানা', 'amount' => 0.0],
                ['note' => 46, 'item' => 'আবগারি শুল্ক', 'amount' => 0.0],
                ['note' => 47, 'item' => 'উন্নয়ন সারচার্জ', 'amount' => 0.0],
                ['note' => 48, 'item' => 'তথ্য প্রযুক্তি উন্নয়ন সারচার্জ', 'amount' => 0.0],
                ['note' => 49, 'item' => 'স্বাস্থ্য সুরক্ষা সারচার্জ', 'amount' => 0.0],
                ['note' => 50, 'item' => 'পরিবেশ সুরক্ষা সারচার্জ', 'amount' => 0.0],
                ['note' => 51, 'item' => 'শেষ করমেয়াদের সমাপনী জের (মূল্য সংযোজন কর)', 'amount' => $opening],
                ['note' => 52, 'item' => 'শেষ করমেয়াদের সমাপনী জের (সম্পূরক শুল্ক)', 'amount' => 0.0],
            ],
        ];
    }

    // ── অংশ-৮: কর পরিশোধের তফসিল (ট্রেজারী জমা) ───────────

    private function part8(float $paidVat): array
    {
        $sub = 'সাবফর্ম - ছ';

        return [
            'title' => 'অংশ-৮: কর পরিশোধের তফসিল (ট্রেজারী জমা)',
            'nature' => 'আইটেম',
            'rows' => [
                ['note' => 53, 'item' => 'বর্তমান করমেয়াদে পরিশোধিত মোট মূসক', 'code' => '১/১১৩৩/অপারেশনাল কোড/০৩১১', 'amount' => $paidVat, 'subform' => $sub],
                ['note' => 54, 'item' => 'বর্তমান করমেয়াদে পরিশোধিত মোট সম্পূরক শুল্ক', 'code' => '১/১১৩৩/অপারেশনাল কোড/০৭১১-০৭২১', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 55, 'item' => 'অপরিশোধিত মূসকের জন্য সুদ', 'code' => '১/১১৩৩/অপারেশনাল কোড/০৩১১', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 56, 'item' => 'অপরিশোধিত সম্পূরক শুল্ক এর জন্য সুদ', 'code' => '১/১১৩৩/অপারেশনাল কোড/০৭১১-০৭২১', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 57, 'item' => 'অর্থদন্ড ও জরিমানা', 'code' => '১/১১০৩/অপারেশনাল কোড/১৯০১', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 58, 'item' => 'আবগারি শুল্ক', 'code' => '১/১১৩৩/অপারেশনাল কোড/০৬০১', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 59, 'item' => 'উন্নয়ন সারচার্জ', 'code' => '১/১১০৩/অপারেশনাল কোড/২২২৫', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 60, 'item' => 'তথ্য প্রযুক্তি উন্নয়ন সারচার্জ', 'code' => '১/১১০৩/অপারেশনাল কোড/২২১৪', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 61, 'item' => 'স্বাস্থ্য সুরক্ষা সারচার্জ', 'code' => '১/১১০৩/অপারেশনাল কোড/২২১২', 'amount' => 0.0, 'subform' => $sub],
                ['note' => 62, 'item' => 'পরিবেশ সুরক্ষা সারচার্জ', 'code' => '১/১১০৩/অপারেশনাল কোড/২২১৩', 'amount' => 0.0, 'subform' => $sub],
            ],
        ];
    }

    private function part9(float $closing): array
    {
        return [
            'title' => 'অংশ-৯: সমাপনী জের (পরবর্তী কর মেয়াদের প্রারম্ভিক জের)',
            'nature' => 'আইটেম',
            'rows' => [
                ['note' => 63, 'item' => 'সমাপনী জের (মূল্য সংযোজন কর)', 'amount' => $closing],
                ['note' => 64, 'item' => 'সমাপনী জের (সম্পূরক শুল্ক)', 'amount' => 0.0],
            ],
        ];
    }

    // ── ডেটা ভাগ করা ────────────────────────────────────

    /** মূসক-৬.২ এর বিক্রয় করহার ধরে ভাগ: ০% → অব্যাহতি, ১৫% → আদর্শ, বাকি → ভিন্ন হার */
    private function supply(string $month): array
    {
        $buckets = ['exempt' => ['value' => 0.0, 'vat' => 0.0, 'sd' => 0.0], 'standard' => ['value' => 0.0, 'vat' => 0.0, 'sd' => 0.0], 'other' => ['value' => 0.0, 'vat' => 0.0, 'sd' => 0.0]];

        foreach ($this->reports->sales($month)['rows'] as $row) {
            if ($row['cancelled']) {
                continue; // বাতিল চালান দাখিলপত্রে যায় না
            }
            $key = $this->bucket((float) $row['net'], (float) $row['vat']);
            $buckets[$key]['value'] += (float) $row['net'];
            $buckets[$key]['vat'] += (float) $row['vat'];
            $buckets[$key]['sd'] += (float) $row['sd'];
        }

        return array_map(fn (array $b) => array_map(fn (float $v) => round($v, 2), $b), $buckets);
    }

    /** মূসক-৬.১ এর ক্রয় একইভাবে ভাগ; সবই স্থানীয় ক্রয় (আমদানি নেই) */
    private function input(string $month): array
    {
        $buckets = ['exempt' => ['value' => 0.0, 'vat' => 0.0], 'standard' => ['value' => 0.0, 'vat' => 0.0], 'other' => ['value' => 0.0, 'vat' => 0.0]];

        foreach ($this->reports->purchases($month)['rows'] as $row) {
            $key = $this->bucket((float) $row['net'], (float) $row['vat']);
            $buckets[$key]['value'] += (float) $row['net'];
            $buckets[$key]['vat'] += (float) $row['vat'];
        }

        return array_map(fn (array $b) => array_map(fn (float $v) => round($v, 2), $b), $buckets);
    }

    private function bucket(float $net, float $vat): string
    {
        if ($vat <= 0.0) {
            return 'exempt';
        }

        return $net > 0.0 && abs($vat / $net * 100 - self::STANDARD_RATE) < 0.05 ? 'standard' : 'other';
    }

    /** গত করমেয়াদের সমাপনী জের: রেয়াত বিক্রয়ের মূসকের চেয়ে বেশি হলে যতটা বাকি ছিল */
    private function closing(string $month): float
    {
        $vat = (float) $this->reports->sales($month)['totals']['vat'];
        $rebate = (float) $this->reports->purchases($month)['totals']['rebate'];

        return round(max($rebate - $vat, 0.0), 2);
    }

    // ── ছোট সাহায্যকারী ──────────────────────────────────

    private function sum(array $rows, string $key): float
    {
        return round(array_sum(array_column($rows, $key)), 2);
    }

    private function cell(array $part, int $note, string $key): float
    {
        foreach ($part['rows'] as $row) {
            if ($row['note'] === $note) {
                return (float) ($row[$key] ?? 0.0);
            }
        }

        return 0.0;
    }

    private function start(string $month): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
    }

    private function previous(string $month): string
    {
        return $this->start($month)->subMonthNoOverflow()->format('Y-m');
    }
}
