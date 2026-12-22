<?php

return [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'home_stop_id' => env('HOME_STOP_ID'),
    'ngrok_api_url' => env('TELEGRAM_NGROK_API_URL', 'http://127.0.0.1:4040/api/tunnels'),
];
