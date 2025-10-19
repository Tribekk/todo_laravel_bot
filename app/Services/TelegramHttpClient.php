<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramHttpClient
{
    private int $timeout;

    public function __construct()
    {
        $this->timeout = (int) config('services.telegram.polling_timeout', 60);
    }

    public function make(): PendingRequest
    {
        $token = config('services.telegram.bot_token');
        if (!$token) {
            throw new RuntimeException('TELEGRAM_BOT_TOKEN не задан в .env.');
        }

        return Http::withoutVerifying()->timeout($this->timeout + 10)
            ->connectTimeout(10)
            ->baseUrl("https://api.telegram.org/bot{$token}/");
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }
}
