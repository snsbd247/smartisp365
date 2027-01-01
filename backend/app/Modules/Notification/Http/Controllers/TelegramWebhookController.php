<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Services\TelegramBot;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Telegram থেকে আসা বার্তা (লগিন ছাড়া, URL এর গোপন টোকেন ও Telegram এর হেডার মিলিয়ে) */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, string $token, TelegramBot $bot): Response
    {
        $secret = TelegramBot::secret();
        if (! $secret || ! hash_equals($secret, $token) || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            abort(404);
        }
        $bot->handle($request->all());

        return response()->noContent(); // Telegram শুধু 200 চায়
    }
}
