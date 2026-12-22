<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\TelegramController;
use App\Services\BusDepartureService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    private const SEND_MESSAGE_URL = 'https://api.telegram.org/botTEST-TOKEN/sendMessage';

    private ?Closure $telegramHandler = null;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bot_token' => 'TEST-TOKEN',
            'telegram.webhook_secret' => 'test-secret',
            'telegram.home_stop_id' => 'HOME',
        ]);
        Http::fake([self::SEND_MESSAGE_URL => fn () => $this->telegramHandler !== null
            ? ($this->telegramHandler)()
            : Http::response(['ok' => true])]);
    }

    public function test_it_replies_to_bus_with_the_next_departures_for_the_home_stop(): void
    {
        Carbon::setTestNow('2026-12-21 06:00:00');
        $this->mockDepartures(['07:15', '07:45', '08:15']);

        $this->sendUpdate('/bus')->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::SEND_MESSAGE_URL
            && $request['chat_id'] === 123
            && $request['text'] === "🚌 ZET 242\n\nNext departures:\n\n".implode(TelegramController::RESULT_SEPARATOR, ['07:15', '07:45', '08:15']));
    }

    public function test_it_asks_for_the_departure_limit_for_the_configured_home_stop(): void
    {
        $this->mock(BusDepartureService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getNextDepartures')
                ->once()
                ->with('HOME', Mockery::type(CarbonInterface::class), TelegramController::DEPARTURE_LIMIT)
                ->andReturn(collect());
        });

        $this->sendUpdate('/bus')->assertOk();
    }

    public function test_it_replies_with_a_friendly_message_when_no_departures_remain(): void
    {
        $this->mockDepartures([]);

        $this->sendUpdate('/bus')->assertOk();

        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'No more departures today'));
    }

    public function test_it_accepts_the_command_with_a_bot_name_suffix(): void
    {
        $this->mockDepartures(['07:15']);

        $this->sendUpdate('/bus@family_zet_bot')->assertOk();

        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], '07:15'));
    }

    public function test_it_explains_the_available_command_for_other_messages(): void
    {
        $this->sendUpdate('hello')->assertOk();

        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'Send /bus'));
    }

    public function test_it_ignores_updates_without_message_text(): void
    {
        $this->postJson('/api/telegram/webhook', ['edited_message' => ['text' => '/bus']], $this->secretHeader())
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_it_rejects_requests_with_a_wrong_secret(): void
    {
        $this->sendUpdate('/bus', ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_it_rejects_requests_without_a_secret(): void
    {
        $this->sendUpdate('/bus', [])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_it_rejects_every_request_when_no_secret_is_configured(): void
    {
        config(['telegram.webhook_secret' => null]);

        $this->sendUpdate('/bus', ['X-Telegram-Bot-Api-Secret-Token' => ''])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_it_logs_and_still_acknowledges_when_telegram_rejects_the_message(): void
    {
        Log::spy();
        $this->telegramHandler = fn () => Http::response(['ok' => false], 500);
        $this->mockDepartures(['07:15']);

        $this->sendUpdate('/bus')->assertOk();

        Log::shouldHaveReceived('error')->once();
    }

    public function test_it_logs_and_still_acknowledges_when_telegram_is_unreachable(): void
    {
        Log::spy();
        $this->telegramHandler = fn () => throw new ConnectionException('Connection refused');
        $this->mockDepartures(['07:15']);

        $this->sendUpdate('/bus')->assertOk();

        Log::shouldHaveReceived('error')->once();
    }

    /**
     * @param  array<string, string>|null  $headers
     */
    private function sendUpdate(string $text, ?array $headers = null): TestResponse
    {
        return $this->postJson('/api/telegram/webhook', [
            'message' => ['chat' => ['id' => 123], 'text' => $text],
        ], $headers ?? $this->secretHeader());
    }

    /**
     * @return array<string, string>
     */
    private function secretHeader(): array
    {
        return ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret'];
    }

    /**
     * @param  list<string>  $times  local H:i times today
     */
    private function mockDepartures(array $times): void
    {
        $departures = collect($times)->map(fn (string $time): array => [
            'trip_id' => 't',
            'headsign' => null,
            'departs_at' => CarbonImmutable::parse("2026-12-21 {$time}", 'Europe/Zagreb'),
        ]);

        $this->mock(BusDepartureService::class, function (MockInterface $mock) use ($departures): void {
            $mock->shouldReceive('getNextDepartures')->andReturn($departures);
        });
    }
}
