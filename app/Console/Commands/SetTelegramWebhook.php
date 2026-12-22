<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

#[Signature('telegram:set-webhook {url? : Public base URL, auto-detected from ngrok if omitted}')]
#[Description('Registers the Telegram bot webhook for the given public URL or the running ngrok tunnel')]
class SetTelegramWebhook extends Command
{
    private const string WEBHOOK_PATH = '/api/telegram/webhook';

    public function handle(): int
    {
        $token = (string) config('telegram.bot_token');
        $secret = (string) config('telegram.webhook_secret');

        if ($token === '' || $secret === '') {
            $this->error('TELEGRAM_BOT_TOKEN and TELEGRAM_WEBHOOK_SECRET must be set.');

            return self::FAILURE;
        }

        $baseUrl = $this->argument('url') ?? $this->detectNgrokUrl();

        if (! is_string($baseUrl) || $baseUrl === '') {
            return self::FAILURE;
        }

        $webhookUrl = rtrim($baseUrl, '/').self::WEBHOOK_PATH;

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->post($this->apiUrl($token, 'setWebhook'), [
                    'url' => $webhookUrl,
                    'secret_token' => $secret,
                ]);
        } catch (ConnectionException $exception) {
            Log::error('Telegram setWebhook failed to connect.', ['message' => $exception->getMessage()]);
            $this->error('Could not reach the Telegram API.');

            return self::FAILURE;
        }

        if ($response->failed() || $response->json('ok') !== true) {
            $this->error('Telegram rejected the webhook: '.($response->json('description') ?? $response->status()));

            return self::FAILURE;
        }

        $this->info("Webhook registered: {$webhookUrl}");
        $this->printWebhookInfo($token);

        return self::SUCCESS;
    }

    private function detectNgrokUrl(): ?string
    {
        $apiUrl = (string) config('telegram.ngrok_api_url');

        try {
            $tunnels = Http::connectTimeout(2)->timeout(5)->get($apiUrl)->json('tunnels', []);
        } catch (ConnectionException) {
            $tunnels = [];
        }

        foreach (is_array($tunnels) ? $tunnels : [] as $tunnel) {
            $publicUrl = $tunnel['public_url'] ?? null;

            if (is_string($publicUrl) && str_starts_with($publicUrl, 'https://')) {
                $this->line("Detected ngrok tunnel: {$publicUrl}");

                return $publicUrl;
            }
        }

        $this->error("No https ngrok tunnel found at {$apiUrl}. Start ngrok or pass the public URL as an argument.");

        return null;
    }

    private function printWebhookInfo(string $token): void
    {
        try {
            $info = Http::connectTimeout(5)->timeout(10)->get($this->apiUrl($token, 'getWebhookInfo'))->json(
                'result',
                []
            );
        } catch (ConnectionException) {
            $this->warn('Could not fetch webhook info to verify.');

            return;
        }

        $this->line('Telegram reports URL: '.($info['url'] ?? 'n/a'));

        if (! empty($info['last_error_message'])) {
            $this->warn('Last error: '.$info['last_error_message']);
        }
    }

    private function apiUrl(string $token, string $method): string
    {
        return "https://api.telegram.org/bot{$token}/{$method}";
    }
}
