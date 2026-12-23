<?php

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Models\TicketAttachment;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/** টিকেটের ছবি/ফাইল ডিস্ক থেকে খুলে পাঠানো (কে দেখতে পারবে তা কন্ট্রোলার আগে দেখে নেয়) */
trait ServesTicketFiles
{
    private function fileResponse(TicketAttachment $attachment): Response
    {
        $content = Storage::disk('local')->get($attachment->path);
        abort_if($content === null, 404);

        return response(Crypt::decryptString($content), 200, [
            'Content-Type' => $attachment->mime,
            'Content-Disposition' => "inline; filename*=UTF-8''".rawurlencode($attachment->name),
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
