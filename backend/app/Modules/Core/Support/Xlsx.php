<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Http\Middleware\Localize;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel ডাউনলোড (কাস্টমার export, স্টেটমেন্ট, রিপোর্ট), যে ভাষা বেছে নেওয়া আছে সেই ভাষায়। সারি generator হলে মেমোরিতে সব একসাথে থাকে না। */
final class Xlsx
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>  $rows
     * @param  list<list<mixed>>  $before  হেডারের আগের সারি (শিরোনাম, তারিখ)
     */
    public static function download(string $name, array $header, iterable $rows, array $before = []): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();
        $lang = Localize::lang(request());
        $to = $lang ? Translator::for($lang) : null;
        foreach ($before as $row) {
            $writer->addRow(self::row($row, $to, $bold));
        }
        $writer->addRow(self::row($header, $to, $bold));
        foreach ($rows as $row) {
            $writer->addRow(self::row($row, $to));
        }
        $writer->close();

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store'])
            ->deleteFileAfterSend();
    }

    /** কারও নাম বা নোটে "=" দিয়ে শুরু লেখা থাকলে সেটা যেন Excel এ ফর্মুলা হয়ে না চলে */
    private static function row(array $values, ?Translator $to, ?Style $style = null): Row
    {
        $values = $to ? array_map(fn ($v) => is_string($v) ? $to->text($v) : $v, $values) : $values;

        return new Row(array_map(fn ($v) => is_string($v) && str_starts_with($v, '=') ? new StringCell($v, $style) : Cell::fromValue($v, $style), $values));
    }
}
