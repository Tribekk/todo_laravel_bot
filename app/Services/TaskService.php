<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaskService
{
    public function __construct(private readonly StatusService $statusService)
    {
    }

    public function board(int $userId): array
    {
        $statuses = $this->statusService->all();

        $tasks = DB::table('tasks')
            ->select(
                'tasks.id',
                'tasks.title',
                'tasks.description',
                'tasks.status_id',
                'tasks.category_id',
                'tasks.due_at',
                'tasks.completed_at',
                'tasks.sort_order',
                'tasks.created_at',
                'tasks.updated_at',
                'categories.name as category_name',
                'categories.color as category_color',
                'statuses.slug as status_slug',
                'statuses.name as status_name',
                'statuses.color as status_color'
            )
            ->leftJoin('categories', 'categories.id', '=', 'tasks.category_id')
            ->join('statuses', 'statuses.id', '=', 'tasks.status_id')
            ->where('tasks.user_id', $userId)
            ->orderBy('tasks.status_id')
            ->orderBy('tasks.sort_order')
            ->orderBy('tasks.created_at')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $grouped = [];
        foreach ($statuses as $status) {
            $grouped[$status['id']] = array_values(array_filter($tasks, fn ($task) => (int) $task['status_id'] === (int) $status['id']));
        }

        foreach ($grouped as &$statusTasks) {
            foreach ($statusTasks as &$task) {
                $task = $this->transformTask($task);
            }
        }

        $result = [];
        foreach ($statuses as $status) {
            $result[] = [
                'status' => $status,
                'tasks' => $grouped[$status['id']] ?? [],
            ];
        }

        return $result;
    }

    public function listWithFilters(int $userId, array $filters): array
    {
        $query = DB::table('tasks')
            ->select(
                'tasks.id',
                'tasks.title',
                'tasks.description',
                'tasks.status_id',
                'tasks.category_id',
                'tasks.due_at',
                'tasks.completed_at',
                'tasks.sort_order',
                'tasks.created_at',
                'tasks.updated_at',
                'categories.name as category_name',
                'categories.color as category_color',
                'statuses.slug as status_slug',
                'statuses.name as status_name',
                'statuses.color as status_color'
            )
            ->leftJoin('categories', 'categories.id', '=', 'tasks.category_id')
            ->join('statuses', 'statuses.id', '=', 'tasks.status_id')
            ->where('tasks.user_id', $userId);

        if (!empty($filters['status_ids'])) {
            $query->whereIn('tasks.status_id', array_map('intval', (array) $filters['status_ids']));
        }

        if (!empty($filters['category_id'])) {
            $query->where('tasks.category_id', (int) $filters['category_id']);
        }

        if (!empty($filters['due_before'])) {
            $query->where('tasks.due_at', '<', $filters['due_before']);
        }

        if (!empty($filters['due_after'])) {
            $query->where('tasks.due_at', '>=', $filters['due_after']);
        }

        if (!empty($filters['overdue'])) {
            $query->whereNotNull('tasks.due_at')->where('tasks.due_at', '<', Carbon::now())->whereNull('tasks.completed_at');
        }

        $query->orderBy('tasks.due_at', 'asc')->orderBy('tasks.created_at', 'asc');

        return $query->get()->map(fn ($row) => $this->transformTask((array) $row))->all();
    }

    public function create(int $userId, array $payload): array
    {
        $data = $this->validate($userId, $payload);

        $id = DB::table('tasks')->insertGetId([
            'user_id' => $userId,
            'status_id' => $data['status_id'],
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'description' => $data['description'],
            'due_at' => $data['due_at'],
            'completed_at' => $data['completed_at'],
            'sort_order' => $this->nextSortOrder($userId, $data['status_id']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->find($userId, $id);
    }

    public function update(int $userId, int $taskId, array $payload): array
    {
        $task = $this->rawTask($userId, $taskId);
        $data = $this->validate($userId, $payload, $task);

        $updates = [
            'title' => $data['title'],
            'description' => $data['description'],
            'category_id' => $data['category_id'],
            'due_at' => $data['due_at'],
            'updated_at' => now(),
        ];

        if ($task['status_id'] !== $data['status_id']) {
            $updates['status_id'] = $data['status_id'];
            $updates['sort_order'] = $this->nextSortOrder($userId, $data['status_id']);
        }

        if ($task['completed_at'] !== $data['completed_at']) {
            $updates['completed_at'] = $data['completed_at'];
        }

        DB::table('tasks')
            ->where('user_id', $userId)
            ->where('id', $taskId)
            ->update($updates);

        return $this->find($userId, $taskId);
    }

    public function delete(int $userId, int $taskId): void
    {
        $deleted = DB::table('tasks')
            ->where('user_id', $userId)
            ->where('id', $taskId)
            ->delete();

        if (!$deleted) {
            throw ValidationException::withMessages([
                'task' => 'Задача не найдена.',
            ]);
        }
    }

    public function setCompleted(int $userId, int $taskId, bool $completed): array
    {
        $task = $this->rawTask($userId, $taskId);

        $doneStatusId = $this->statusService->idBySlug('done');
        if ($doneStatusId === null) {
            throw ValidationException::withMessages([
                'status' => 'Статус "выполнено" не настроен.',
            ]);
        }

        $targetStatus = $completed ? $doneStatusId : $this->statusService->defaultId();
        $completedAt = $completed ? Carbon::now() : null;

        DB::table('tasks')
            ->where('user_id', $userId)
            ->where('id', $taskId)
            ->update([
                'status_id' => $targetStatus,
                'completed_at' => $completedAt,
                'sort_order' => $this->nextSortOrder($userId, $targetStatus),
                'updated_at' => now(),
            ]);

        return $this->find($userId, $taskId);
    }

    public function reorder(int $userId, int $statusId, array $taskIds): void
    {
        $this->statusService->ensureExists($statusId);
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));

        $existing = DB::table('tasks')
            ->where('user_id', $userId)
            ->where('status_id', $statusId)
            ->pluck('id')
            ->all();

        $missing = array_diff($taskIds, $existing);
        if (!empty($missing)) {
            throw ValidationException::withMessages([
                'order' => 'Некоторые задачи отсутствуют в указанном статусе.',
            ]);
        }

        foreach ($taskIds as $index => $taskId) {
            DB::table('tasks')
                ->where('user_id', $userId)
                ->where('id', $taskId)
                ->update([
                    'sort_order' => $index + 1,
                    'updated_at' => now(),
                ]);
        }
    }

    public function move(int $userId, int $taskId, int $targetStatusId, ?int $targetCategoryId = null): array
    {
        $task = $this->rawTask($userId, $taskId);
        $this->statusService->ensureExists($targetStatusId);
        $categoryId = $this->validateCategory($userId, $targetCategoryId);

        $completedAt = $task['completed_at'];
        $doneStatusId = $this->statusService->idBySlug('done');
        if ($doneStatusId !== null) {
            if ($targetStatusId === $doneStatusId) {
                $completedAt = $completedAt ?: Carbon::now();
            } elseif ($task['status_id'] === $doneStatusId) {
                $completedAt = null;
            }
        }

        DB::table('tasks')
            ->where('user_id', $userId)
            ->where('id', $taskId)
            ->update([
                'status_id' => $targetStatusId,
                'category_id' => $categoryId,
                'completed_at' => $completedAt,
                'sort_order' => $this->nextSortOrder($userId, $targetStatusId),
                'updated_at' => now(),
            ]);

        return $this->find($userId, $taskId);
    }

    public function createFromPhrase(int $userId, string $phrase): array
    {
        $phrase = trim($phrase);
        if ($phrase === '') {
            throw ValidationException::withMessages([
                'message' => 'Сообщение не должно быть пустым.',
            ]);
        }

        $pattern = '/соз(дать|дай)\s+задач[уия]\s+"(?P<title>[^"]+)"(?:\s+на\s+(?P<due>.+))?/ui';
        if (!preg_match($pattern, $phrase, $matches)) {
            throw ValidationException::withMessages([
                'message' => 'Не удалось распознать команду создания задачи.',
            ]);
        }

        $title = trim($matches['title']);
        $due = isset($matches['due']) ? trim($matches['due']) : null;

        $dueAt = $this->parseDuePhrase($due);

        return $this->create($userId, [
            'title' => $title,
            'due_at' => $dueAt?->toDateTimeString(),
        ]);
    }

    private function validate(int $userId, array $payload, ?array $existing = null): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Название обязательно.',
            ]);
        }

        $description = trim((string) ($payload['description'] ?? '')) ?: null;
        $statusId = (int) ($payload['status_id'] ?? 0);
        $categoryId = $this->validateCategory($userId, $payload['category_id'] ?? null);
        $dueAt = $this->parseDate($payload['due_at'] ?? null);

        if ($statusId <= 0) {
            $statusId = $existing['status_id'] ?? $this->statusService->defaultId();
        } else {
            $this->statusService->ensureExists($statusId);
        }

        $completedAt = null;
        if (Arr::exists($payload, 'completed_at')) {
            $completedAt = $payload['completed_at'] ? $this->parseDate($payload['completed_at']) : null;
        } elseif ($existing !== null) {
            $completedAt = $existing['completed_at'];
        }

        $doneStatusId = $this->statusService->idBySlug('done');
        if ($doneStatusId !== null) {
            if ($statusId === $doneStatusId && $completedAt === null) {
                $completedAt = Carbon::now();
            }
            if ($statusId !== $doneStatusId) {
                $completedAt = null;
            }
        }

        return [
            'title' => $title,
            'description' => $description,
            'status_id' => $statusId,
            'category_id' => $categoryId,
            'due_at' => $dueAt?->toDateTimeString(),
            'completed_at' => $completedAt?->toDateTimeString(),
        ];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'date' => 'Не удалось распознать дату.',
            ]);
        }
    }

    private function parseDuePhrase(?string $phrase): ?Carbon
    {
        if ($phrase === null || $phrase === '') {
            return null;
        }

        $phrase = mb_strtolower($phrase);
        $now = Carbon::now();

        return match (true) {
            str_contains($phrase, 'сегодня') => $now->copy()->endOfDay(),
            str_contains($phrase, 'завтра') => $now->copy()->addDay()->endOfDay(),
            str_contains($phrase, 'послезавтра') => $now->copy()->addDays(2)->endOfDay(),
            preg_match('/(\d{1,2})[.\/-](\d{1,2})(?:[.\/-](\d{2,4}))?/', $phrase, $m) => $this->dateFromNumeric($m),
            default => null,
        };
    }

    private function dateFromNumeric(array $match): Carbon
    {
        $day = (int) $match[1];
        $month = (int) $match[2];
        $year = isset($match[3]) ? (int) $match[3] : (int) Carbon::now()->format('Y');
        if ($year < 100) {
            $year += 2000;
        }

        return Carbon::createFromDate($year, $month, $day)->endOfDay();
    }

    private function validateCategory(int $userId, mixed $categoryId): ?int
    {
        if ($categoryId === null || $categoryId === '') {
            return null;
        }

        $categoryId = (int) $categoryId;
        if ($categoryId <= 0) {
            return null;
        }

        $exists = DB::table('categories')
            ->where('user_id', $userId)
            ->where('id', $categoryId)
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'category_id' => 'Категория не найдена.',
            ]);
        }

        return $categoryId;
    }

    private function nextSortOrder(int $userId, int $statusId): int
    {
        $max = DB::table('tasks')
            ->where('user_id', $userId)
            ->where('status_id', $statusId)
            ->max('sort_order');

        return ((int) $max) + 1;
    }

    private function rawTask(int $userId, int $taskId): array
    {
        $task = DB::table('tasks')
            ->where('user_id', $userId)
            ->where('id', $taskId)
            ->first();

        if ($task === null) {
            throw ValidationException::withMessages([
                'task' => 'Задача не найдена.',
            ]);
        }

        return (array) $task;
    }

    private function find(int $userId, int $taskId): array
    {
        $task = DB::table('tasks')
            ->select(
                'tasks.*',
                'categories.name as category_name',
                'categories.color as category_color',
                'statuses.slug as status_slug',
                'statuses.name as status_name',
                'statuses.color as status_color'
            )
            ->leftJoin('categories', 'categories.id', '=', 'tasks.category_id')
            ->join('statuses', 'statuses.id', '=', 'tasks.status_id')
            ->where('tasks.user_id', $userId)
            ->where('tasks.id', $taskId)
            ->first();

        if ($task === null) {
            throw ValidationException::withMessages([
                'task' => 'Задача не найдена.',
            ]);
        }

        return $this->transformTask((array) $task);
    }

    private function transformTask(array $task): array
    {
        return [
            'id' => (int) $task['id'],
            'title' => $task['title'],
            'description' => $task['description'],
            'status_id' => (int) $task['status_id'],
            'status_slug' => $task['status_slug'] ?? null,
            'status_name' => $task['status_name'] ?? null,
            'status_color' => $task['status_color'] ?? null,
            'category_id' => $task['category_id'] !== null ? (int) $task['category_id'] : null,
            'category_name' => $task['category_name'] ?? null,
            'category_color' => $task['category_color'] ?? null,
            'due_at' => $task['due_at'],
            'completed_at' => $task['completed_at'],
            'sort_order' => (int) ($task['sort_order'] ?? 0),
            'created_at' => $task['created_at'],
            'updated_at' => $task['updated_at'],
        ];
    }
}
