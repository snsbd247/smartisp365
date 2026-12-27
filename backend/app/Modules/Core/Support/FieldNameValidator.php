<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Http\Middleware\Localize;
use Illuminate\Validation\Validator;

/** ফর্মের ঘরের নাম বাংলায় না পেলে কোডের নাম (purchase_order_id) পর্দায় না দেখিয়ে "এই ঘর" লেখে */
final class FieldNameValidator extends Validator
{
    public function getDisplayableAttribute($attribute)
    {
        $name = parent::getDisplayableAttribute($attribute);
        if (Localize::lang(request()) === null || $name !== str_replace('_', ' ', str($attribute)->snake()->value())) {
            return $name;
        }
        // "items.0.amount" → "amount"
        $last = collect(explode('.', $attribute))->last(fn ($part) => ! is_numeric($part));
        $known = $this->translator->get('validation.attributes');

        return is_array($known) && isset($known[$last]) ? $known[$last] : 'এই ঘর';
    }
}
