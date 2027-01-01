<?php

namespace App\Modules\Accounts\Console;

use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Services\MushakService;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Console\Command;

/**
 * BIN দেওয়ার আগের বিলগুলোতে মূসক-৬.৩ এর নম্বর বসায় — তারিখের ক্রমে, সাধারণ ও ডেডিকেটেড
 * বিল একসাথে, তাই সিরিজ ধারাবাহিক থাকে। একবার নম্বর পাওয়া বিল আর ছোঁয়া হয় না।
 */
class MushakBackfill extends Command
{
    protected $signature = 'mushak:backfill {--from= : এই তারিখ থেকে (YYYY-MM-DD)} {--limit=5000 : সর্বোচ্চ কতটি বিল}';

    protected $description = 'পুরোনো বিলে মূসক-৬.৩ চালানের নম্বর বসায়';

    public function handle(MushakService $mushak): int
    {
        if (! Mushak::enabled()) {
            $this->error(Mushak::NEEDS_BIN);

            return self::FAILURE;
        }
        $from = $this->option('from');
        $limit = max(1, (int) $this->option('limit'));

        $bills = Invoice::withoutGlobalScopes()->whereNull('challan_no')->where('status', '!=', 'cancelled')->where('total', '>', 0)
            ->when($from, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->orderBy('created_at')->orderBy('id')->limit($limit)
            ->get(['id', 'created_at'])->map(fn ($i) => ['at' => $i->created_at, 'model' => Invoice::class, 'id' => $i->id])
            ->concat(DedicatedInvoice::whereNull('challan_no')->where('status', '!=', 'cancelled')->where('generated_by', '!=', 'opening')->where('total', '>', 0)
                ->when($from, fn ($q, $v) => $q->whereDate('issue_date', '>=', $v))->orderBy('issue_date')->orderBy('id')->limit($limit)
                ->get(['id', 'issue_date'])->map(fn ($i) => ['at' => $i->issue_date, 'model' => DedicatedInvoice::class, 'id' => $i->id]))
            ->sortBy('at')->values()->take($limit);

        if ($bills->isEmpty()) {
            $this->info('নতুন করে নম্বর বসানোর মতো কোনো বিল নেই');

            return self::SUCCESS;
        }
        $bar = $this->output->createProgressBar($bills->count());
        $done = 0;
        foreach ($bills as $row) {
            $invoice = $row['model'] === Invoice::class ? Invoice::withoutGlobalScopes()->find($row['id']) : DedicatedInvoice::find($row['id']);
            if ($invoice) {
                $mushak->issue($invoice);
                $done++;
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        $this->info("{$done} টি বিলে চালানের নম্বর বসানো হয়েছে");

        return self::SUCCESS;
    }
}
