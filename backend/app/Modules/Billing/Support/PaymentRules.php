<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** হাতে পেমেন্ট নেওয়ার একই নিয়ম — Studio ও স্টাফ প্যানেল */
final class PaymentRules
{
    /** @param  list<string>  $methods */
    public static function validate(Request $request, array $methods = Payment::METHODS, bool $backdate = true): array
    {
        $rules = [
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999'],
            'method' => ['required', Rule::in($methods)],
            'reference' => ['nullable', 'string', 'max:100', Rule::requiredIf(in_array($request->input('method'), ['bkash', 'nagad'], true)),
                // একই TrxID দুবার তোলা আটকায়
                Rule::unique('payments')->where('method', $request->input('method'))->where('status', 'verified')],
            'note' => ['nullable', 'string', 'max:500'],
        ];
        if ($backdate) {
            $rules['paid_at'] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'];
        }

        return $request->validate($rules, ['reference.unique' => 'এই TrxID দিয়ে আগেই পেমেন্ট নেওয়া হয়েছে']);
    }
}
