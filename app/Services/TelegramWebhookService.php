<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class TelegramWebhookService
{
    public function __construct(
        private readonly TelegramBotService $bot,
        private readonly TelegramHttpClient $client,
    ) {
    }

    public function handle(array $update): void
    {
        try {
            $responses = $this->bot->processUpdate($update);
        } catch (\Throwable $exception) {
            Log::error('Ошибка обработки обновления Telegram', ['exception' => $exception, 'update' => $update]);
            return;
        }

        if ($responses === []) {
            return;
        }

        try {
            $http = $this->client->make();
        } catch (RuntimeException $exception) {
            Log::error('Telegram bot token не задан', ['exception' => $exception]);
            return;
        }

        foreach ($responses as $payload) {
            $method = $payload['method'] ?? 'sendMessage';
            unset($payload['method']);

            $result = $http->post($method, $payload);
            if (!$result->successful()) {
                Log::warning('Ошибка отправки сообщения Telegram', [
                    'response' => $result->body(),
                    'payload' => $payload,
                ]);
            }
        }
    }
}
