<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->categories->listForUser($request->user()->id));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(
            $this->categories->create($request->user()->id, $request->all()),
            201
        );
    }

    public function update(Request $request, int $category): JsonResponse
    {
        return response()->json(
            $this->categories->update($request->user()->id, $category, $request->all())
        );
    }

    public function destroy(Request $request, int $category): JsonResponse
    {
        $this->categories->delete($request->user()->id, $category);

        return response()->json(['status' => 'ok']);
    }

    public function reorder(Request $request): JsonResponse
    {
        $this->categories->reorder($request->user()->id, $request->input('order', []));

        return response()->json(['status' => 'ok']);
    }
}
