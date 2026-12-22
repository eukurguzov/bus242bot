<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BusDepartureService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramController extends Controller
{
    public const int DEPARTURE_LIMIT = 2;

    public const string RESULT_SEPARATOR = ' | ';

    public function handle(Request $request, BusDepartureService $departures): JsonResponse
    {
        if (! $this->hasValidSecret($request)) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $chatId = $request->input('message.chat.id');
        $text = $request->input('message.text');

        if ($chatId === null || ! is_string($text)) {
            return response()->json(['status' => 'ok']);
        }

        $reply = $this->commandName($text) === '/bus'
            ? $this->buildDeparturesReply($departures)
            : 'Send /bus to see the next ZET 242 departures.';

        $this->sendMessage($chatId, $reply);

        return response()->json(['status' => 'ok']);
    }

    private function hasValidSecret(Request $request): bool
    {
        $expectedSecret = (string) config('telegram.webhook_secret');

        return $expectedSecret !== ''
            && hash_equals($expectedSecret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'));
    }

    private function commandName(string $text): string
    {
        $firstWord = preg_split('/\s+/', trim($text))[0];

        return strtolower(explode('@', $firstWord)[0]);
    }

    private function buildDeparturesReply(BusDepartureService $departures): string
    {
        $nextDepartures = $departures->getNextDepartures(
            (string) config('telegram.home_stop_id'),
            now(),
            self::DEPARTURE_LIMIT,
        );

        if ($nextDepartures->isEmpty()) {
            return "🚌 ZET 242\n\nNo more departures today. Have a good rest of the day!";
        }

        $times = $nextDepartures
            ->map(fn (array $departure): string => $departure['departs_at']->format('H:i'))
            ->implode(self::RESULT_SEPARATOR);

        return "🚌 ZET 242\n\nNext departures:\n\n{$times}";
    }

    private function sendMessage(int|string $chatId, string $text): void
    {
        $token = config('telegram.bot_token');

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $text,
                ]);
        } catch (ConnectionException $exception) {
            Log::error('Telegram sendMessage failed to connect.', ['message' => $exception->getMessage()]);

            return;
        }

        if ($response->failed()) {
            Log::error('Telegram sendMessage was rejected.', ['status' => $response->status(), 'body' => $response->body()]);
        }
    }
}
