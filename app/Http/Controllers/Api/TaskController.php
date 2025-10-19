<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks)
    {
    }

    public function board(Request $request): JsonResponse
    {
        return response()->json($this->tasks->board($request->user()->id));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(
            $this->tasks->create($request->user()->id, $request->all()),
            201
        );
    }

    public function update(Request $request, int $task): JsonResponse
    {
        return response()->json(
            $this->tasks->update($request->user()->id, $task, $request->all())
        );
    }

    public function destroy(Request $request, int $task): JsonResponse
    {
        $this->tasks->delete($request->user()->id, $task);

        return response()->json(['status' => 'ok']);
    }

    public function move(Request $request, int $task): JsonResponse
    {
        return response()->json(
            $this->tasks->move(
                $request->user()->id,
                $task,
                (int) $request->input('status_id'),
                $request->input('category_id')
            )
        );
    }

    public function reorder(Request $request, int $status): JsonResponse
    {
        $this->tasks->reorder($request->user()->id, $status, $request->input('order', []));

        return response()->json(['status' => 'ok']);
    }

    public function complete(Request $request, int $task): JsonResponse
    {
        return response()->json(
            $this->tasks->setCompleted($request->user()->id, $task, (bool) $request->input('completed'))
        );
    }
}
