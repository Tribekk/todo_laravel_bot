<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TelegramLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramLinkController extends Controller
{
    public function __construct(private readonly TelegramLinkService $links)
    {
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(
            $this->links->createLink($request->user()->id)
        );
    }
}
