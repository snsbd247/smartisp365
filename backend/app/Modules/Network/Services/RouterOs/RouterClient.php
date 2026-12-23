<?php

namespace App\Modules\Network\Services\RouterOs;

/** RouterOS এর সাথে একটা খোলা সংযোগ। টেস্টে এর জায়গায় মেমোরির নকল রাউটার বসে। */
interface RouterClient
{
    /**
     * একটা কমান্ড চালানো।
     *
     * @param  array<string, string|int|bool|null>  $attrs  =name=value; null বাদ যায়, bool হয় yes/no
     * @param  array<string, string>  $where  ?name=value (সব মিলতে হবে)
     * @return list<array<string, string>> !re এর সারি; add হলে [['ret' => '*1A']]
     *
     * @throws RouterException
     */
    public function run(string $command, array $attrs = [], array $where = []): array;

    public function close(): void;
}
