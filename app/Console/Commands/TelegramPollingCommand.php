<?php

namespace App\Console\Commands;

use App\Services\TelegramBotService;
use App\Services\TelegramHttpClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TelegramPollingCommand extends Command
{
    protected $signature = 'telegram:poll {--once : Получить обновления один раз и завершить}';

    protected $description = 'Длинный опрос Telegram Bot API и обработка команд.';

    public function __construct(
        private readonly TelegramBotService $bot,
        private readonly TelegramHttpClient $client,
    )
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $http = $this->client->make();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $timeout = $this->client->getTimeout();

        $offset = 0;
        $singleRun = (bool) $this->option('once');

        $this->info('Запуск long-polling Telegram бота...');

        while (true) {
            $response = $http->post('getUpdates', [
                'timeout' => $timeout,
                'offset' => $offset,
                'allowed_updates' => ['message', 'callback_query'],
            ]);

            if (!$response->successful()) {
                $this->warn('Ошибка получения обновлений: '.$response->body());
                sleep(5);
                if ($singleRun) {
                    break;
                }
                continue;
            }

            $updates = $response->json('result', []);
            foreach ($updates as $update) {
                $offset = $update['update_id'] + 1;
                $this->processUpdate($http, $update);
            }

            if ($singleRun) {
                break;
            }
        }

        return self::SUCCESS;
    }

    private function processUpdate(PendingRequest $http, array $update): void
    {
        try {
            $responses = $this->bot->processUpdate($update);
        } catch (\Throwable $exception) {
            Log::error('Ошибка обработки обновления Telegram', ['exception' => $exception, 'update' => $update]);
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
