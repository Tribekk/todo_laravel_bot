<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StatusService;
use Illuminate\Http\JsonResponse;

class StatusController extends Controller
{
    public function __construct(private readonly StatusService $statuses)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->statuses->all());
    }
}
