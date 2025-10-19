<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    public function listForUser(int $userId): array
    {
        return DB::table('categories')
            ->select('id', 'name', 'color', 'sort_order', 'created_at')
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function create(int $userId, array $payload): array
    {
        $data = $this->validate($userId, $payload);

        if ($data['sort_order'] === 0) {
            $maxOrder = DB::table('categories')
                ->where('user_id', $userId)
                ->max('sort_order');
            $data['sort_order'] = ((int) $maxOrder) + 1;
        }

        $id = DB::table('categories')->insertGetId([
            'user_id' => $userId,
            'name' => $data['name'],
            'color' => $data['color'] ?? null,
            'sort_order' => $data['sort_order'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->findById($userId, $id);
    }

    public function update(int $userId, int $categoryId, array $payload): array
    {
        $data = $this->validate($userId, $payload, $categoryId);

        DB::table('categories')
            ->where('user_id', $userId)
            ->where('id', $categoryId)
            ->update([
                'name' => $data['name'],
                'color' => $data['color'] ?? null,
                'sort_order' => $data['sort_order'],
                'updated_at' => now(),
            ]);

        return $this->findById($userId, $categoryId);
    }

    public function delete(int $userId, int $categoryId): void
    {
        $exists = DB::table('categories')
            ->where('user_id', $userId)
            ->where('id', $categoryId)
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'category' => 'Категория не найдена.',
            ]);
        }

        DB::transaction(function () use ($userId, $categoryId): void {
            DB::table('tasks')
                ->where('user_id', $userId)
                ->where('category_id', $categoryId)
                ->update(['category_id' => null, 'updated_at' => now()]);

            DB::table('categories')
                ->where('user_id', $userId)
                ->where('id', $categoryId)
                ->delete();
        });
    }

    public function reorder(int $userId, array $order): void
    {
        $order = array_values(array_unique(array_map('intval', $order)));
        $categories = DB::table('categories')
            ->select('id')
            ->where('user_id', $userId)
            ->pluck('id')
            ->all();

        $unknown = array_diff($order, $categories);
        if (!empty($unknown)) {
            throw ValidationException::withMessages([
                'sort_order' => 'Переданы неизвестные категории.',
            ]);
        }

        foreach ($order as $index => $categoryId) {
            DB::table('categories')
                ->where('user_id', $userId)
                ->where('id', $categoryId)
                ->update([
                    'sort_order' => $index + 1,
                    'updated_at' => now(),
                ]);
        }
    }

    private function validate(int $userId, array $payload, ?int $categoryId = null): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Название обязательно.',
            ]);
        }

        $color = Arr::get($payload, 'color');
        if ($color !== null && !preg_match('/^#?[0-9a-fA-F]{3,8}$/', $color)) {
            throw ValidationException::withMessages([
                'color' => 'Некорректный цвет.',
            ]);
        }

        if ($color !== null && !str_starts_with($color, '#')) {
            $color = '#'.Str::lower($color);
        }

        $sortOrder = (int) ($payload['sort_order'] ?? 0);

        $query = DB::table('categories')
            ->where('user_id', $userId)
            ->where('name', $name);

        if ($categoryId) {
            $query->where('id', '!=', $categoryId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => 'Категория с таким названием уже существует.',
            ]);
        }

        return [
            'name' => $name,
            'color' => $color,
            'sort_order' => $sortOrder,
        ];
    }

    private function findById(int $userId, int $categoryId): array
    {
        $category = DB::table('categories')
            ->select('id', 'name', 'color', 'sort_order', 'created_at', 'updated_at')
            ->where('user_id', $userId)
            ->where('id', $categoryId)
            ->first();

        if ($category === null) {
            throw ValidationException::withMessages([
                'category' => 'Категория не найдена.',
            ]);
        }

        return (array) $category;
    }
}
