<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/test', function () {

    $token = config('telegram.bot_token');
    $ngrokUrl = config('telegram.ngrok_url');

    $txt = "https://api.telegram.org/bot{$token}/setWebhook?url={$ngrokUrl}/api/telegram/webhook";

    $txt2 = "https://api.telegram.org/bot{$token}/getWebhookInfo";

    dd($txt);
});
