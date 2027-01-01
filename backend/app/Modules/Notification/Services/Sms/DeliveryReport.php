<?php

namespace App\Modules\Notification\Services\Sms;

/** যে প্রোভাইডারকে জিজ্ঞেস করে জানা যায় SMS গ্রাহকের ফোনে পৌঁছেছে কি না */
interface DeliveryReport
{
    /**
     * প্রোভাইডারের message id গুলোর অবস্থা।
     *
     * @param  array<int, string>  $ids
     * @return array<string, string> id => delivered / failed / pending
     */
    public function delivery(array $ids): array;
}
