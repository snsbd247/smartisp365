<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * মূসক-৬.৩ (কর চালানপত্র) এর নম্বর। সাধারণ কাস্টমারের বিল ও ডেডিকেটেড বিল — দুটোতেই একই
 * ধারাবাহিক সিরিজ, অর্থবছর ধরে: `2627-00001`। নম্বর একবার বসলে আর বদলায় না, বাতিল বিলেরও
 * নম্বর রেখে দেওয়া হয় (সিরিজে ফাঁক রাখা যায় না), রেজিস্টারে তখন "বাতিল" লেখা থাকে।
 */
final class MushakService
{
    public function issue(Invoice|DedicatedInvoice $invoice): Invoice|DedicatedInvoice
    {
        if (! Mushak::enabled()) {
            throw new ConflictHttpException(Mushak::NEEDS_BIN);
        }

        return DB::transaction(function () use ($invoice) {
            $fresh = $invoice instanceof Invoice
                ? Invoice::withoutGlobalScopes()->lockForUpdate()->findOrFail($invoice->id)
                : DedicatedInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($fresh->challan_no) {
                return $fresh;
            }
            if (! $this->allowed($fresh)) {
                throw new ConflictHttpException('এই বিলের চালান হয় না');
            }
            $fresh->forceFill(['challan_no' => $this->next($this->date($fresh)), 'challan_at' => now()])->saveQuietly();
            AuditLogger::log('challan_issued', $fresh, [], ['number' => $fresh->number, 'challan_no' => $fresh->challan_no]);

            return $fresh;
        });
    }

    /** বিল তৈরির সাথে সাথেই চালান; BIN না থাকলে বা বিল চালানযোগ্য না হলে চুপচাপ বাদ */
    public function issueQuietly(Invoice|DedicatedInvoice $invoice): void
    {
        if (! Mushak::enabled() || $invoice->challan_no || ! $this->allowed($invoice)) {
            return;
        }
        $this->issue($invoice);
        $invoice->refresh();
    }

    /** পুরোনো বিলগুলোতে নম্বর বসানো (artisan mushak:backfill) — তারিখের ক্রমেই বসে */
    public function next(CarbonInterface $date): string
    {
        $year = $date->month >= 7 ? $date->year : $date->year - 1;
        $prefix = sprintf('%02d%02d-', $year % 100, ($year + 1) % 100);
        $last = max(
            (int) substr((string) Invoice::withoutGlobalScopes()->where('challan_no', 'like', "{$prefix}%")->lockForUpdate()->max('challan_no'), strlen($prefix)),
            (int) substr((string) DedicatedInvoice::where('challan_no', 'like', "{$prefix}%")->lockForUpdate()->max('challan_no'), strlen($prefix)),
        );

        return $prefix.sprintf('%05d', $last + 1);
    }

    private function allowed(Invoice|DedicatedInvoice $invoice): bool
    {
        return $invoice->status !== 'cancelled' && $invoice->generated_by !== 'opening' && $invoice->total > 0;
    }

    private function date(Invoice|DedicatedInvoice $invoice): CarbonInterface
    {
        return $invoice instanceof Invoice ? $invoice->created_at : $invoice->issue_date;
    }
}
