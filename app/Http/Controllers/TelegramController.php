<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class TelegramController extends Controller
{
    public function handle(Request $request)
    {
        $data = $request->all();

        if (! isset($data['message']['text'])) {
            return response()->json(['status' => 'ok']);
        }

        $chatId = $data['message']['chat']['id'];
        $text   = trim($data['message']['text']);

        if (strtolower($text) === 'ping') {
            $replyText = 'pong 🏓';
        } else {
            $replyText = 'Я понимаю только команду "ping"';
        }

        $token = config('telegram.bot_token');
        Http::post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $chatId,
            'text'    => $replyText,
        ]);

        return response()->json(['status' => 'ok']);
    }
}
