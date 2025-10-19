<?php

namespace App\Http\Controllers;

use App\Services\TelegramWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __construct(private readonly TelegramWebhookService $webhook)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $this->webhook->handle($request->all());

        return response()->json(['ok' => true]);
    }
}
