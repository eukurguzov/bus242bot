<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SetTelegramWebhookCommandTest extends TestCase
{
    private const string NGROK_API = 'http://127.0.0.1:4040/api/tunnels';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bot_token' => 'test-token',
            'telegram.webhook_secret' => 'test-secret',
            'telegram.ngrok_api_url' => self::NGROK_API,
        ]);
    }

    public function test_it_registers_the_webhook_for_an_explicit_url(): void
    {
        $this->fakeTelegram();

        $this->artisan('telegram:set-webhook', ['url' => 'https://example.test'])
            ->expectsOutputToContain('Webhook registered: https://example.test/api/telegram/webhook')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/bottest-token/setWebhook')
            && $request['url'] === 'https://example.test/api/telegram/webhook'
            && $request['secret_token'] === 'test-secret');
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::NGROK_API);
    }

    public function test_it_trims_a_trailing_slash_from_the_url(): void
    {
        $this->fakeTelegram();

        $this->artisan('telegram:set-webhook', ['url' => 'https://example.test/'])
            ->expectsOutputToContain('https://example.test/api/telegram/webhook')
            ->assertSuccessful();
    }

    public function test_it_detects_the_https_ngrok_tunnel(): void
    {
        $this->fakeTelegram([
            self::NGROK_API => Http::response(['tunnels' => [
                ['public_url' => 'http://plain.ngrok.test'],
                ['public_url' => 'https://secure.ngrok.test'],
            ]]),
        ]);

        $this->artisan('telegram:set-webhook')
            ->expectsOutputToContain('Webhook registered: https://secure.ngrok.test/api/telegram/webhook')
            ->assertSuccessful();
    }

    public function test_it_fails_when_ngrok_has_no_https_tunnel(): void
    {
        $this->fakeTelegram([self::NGROK_API => Http::response(['tunnels' => []])]);

        $this->artisan('telegram:set-webhook')
            ->expectsOutputToContain('No https ngrok tunnel found')
            ->assertFailed();

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.telegram.org'));
    }

    public function test_it_fails_when_telegram_rejects_the_webhook(): void
    {
        Http::fake([
            'api.telegram.org/*/setWebhook' => Http::response(['ok' => false, 'description' => 'Bad Request: bad webhook'], 400),
        ]);

        $this->artisan('telegram:set-webhook', ['url' => 'https://example.test'])
            ->expectsOutputToContain('Bad Request: bad webhook')
            ->assertFailed();
    }

    public function test_it_fails_when_configuration_is_missing(): void
    {
        config(['telegram.webhook_secret' => null]);
        Http::fake();

        $this->artisan('telegram:set-webhook', ['url' => 'https://example.test'])
            ->expectsOutputToContain('must be set')
            ->assertFailed();

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function fakeTelegram(array $extra = []): void
    {
        Http::fake($extra + [
            'api.telegram.org/*/setWebhook' => Http::response(['ok' => true, 'result' => true]),
            'api.telegram.org/*/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => 'https://example.test/api/telegram/webhook']]),
        ]);
    }
}
