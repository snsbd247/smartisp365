<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** KYC কাগজপত্র: ডিস্কে এনক্রিপ্টেড, দেখলে audit log এ যায় */
class DocumentController extends Controller
{
    use ApiResponse;

    public function store(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(CustomerDocument::TYPES)],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);
        $file = $data['file'];
        $path = "kyc/{$customer->id}/".Str::uuid().'.bin';
        Storage::disk('local')->put($path, Crypt::encryptString($file->get()));

        $document = $customer->documents()->create([
            'type' => $data['type'], 'name' => mb_substr($file->getClientOriginalName(), 0, 200), 'path' => $path,
            'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id,
        ]);

        return $this->ok($document, 'ফাইল যোগ হয়েছে', [], 201);
    }

    public function show(CustomerDocument $document): Response
    {
        $content = Storage::disk('local')->get($document->path);
        abort_if($content === null, 404);
        AuditLogger::log('document_viewed', $document, [], ['name' => $document->name]);

        return response(Crypt::decryptString($content), 200, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => "inline; filename*=UTF-8''".rawurlencode($document->name),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(CustomerDocument $document): JsonResponse
    {
        if ($document->type === 'nid_front' && $document->customer->kyc_status === 'verified') {
            return $this->fail('KYC যাচাই করা আছে। আগে যাচাই বাতিল করুন।', 409);
        }
        $document->delete();
        Storage::disk('local')->delete($document->path);

        return $this->ok(null, 'ফাইল মুছে ফেলা হয়েছে');
    }
}
