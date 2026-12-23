<?php

namespace App\Modules\Support\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/** টিকেট ও ওয়ার্ক অর্ডারের ছবি/ফাইল (name, path, mime) ডিস্ক থেকে খুলে পাঠানো (কে দেখতে পারবে তা কন্ট্রোলার আগে দেখে নেয়) */
trait ServesTicketFiles
{
    private function fileResponse(Model $attachment): Response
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
