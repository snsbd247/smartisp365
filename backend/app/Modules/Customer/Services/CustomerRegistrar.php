<?php

namespace App\Modules\Customer\Services;

use App\Modules\Customer\Models\Customer;

class CustomerRegistrar
{
    /**
     * কাস্টমার তৈরি; code না দিলে পরের নম্বর (যেমন 000123)।
     *
     * @param  array<string, mixed>  $data  nid_number সহ
     */
    public function create(array $data): Customer
    {
        $customer = new Customer;
        $this->fill($customer, $data);
        $customer->status = $data['status'] ?? 'pending';
        $auto = empty($data['code']);
        if ($auto) {
            $customer->code = 'T'.bin2hex(random_bytes(8)); // id জানার পর আসলটা বসে
        }
        $customer->save();
        if ($auto) {
            $number = $customer->id;
            while (Customer::withoutGlobalScopes()->where('code', $code = str_pad((string) $number, 6, '0', STR_PAD_LEFT))->exists()) {
                $number += 100000; // ইমপোর্ট করা পুরোনো কোডের সাথে মিলে গেলে
            }
            $customer->code = $code;
            $customer->saveQuietly();
        }

        return $customer;
    }

    public function fill(Customer $customer, array $data): void
    {
        if (array_key_exists('nid_number', $data)) {
            $customer->setNid($data['nid_number']);
        }
        $customer->fill(array_diff_key($data, array_flip(['nid_number', 'nid_hash', 'status'])));
    }
}
