<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StatusService
{
    public function all(): array
    {
        return DB::table('statuses')
            ->select('id', 'slug', 'name', 'color', 'sort_order')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function idBySlug(string $slug): ?int
    {
        $status = DB::table('statuses')
            ->select('id')
            ->where('slug', $slug)
            ->first();

        return $status?->id ? (int) $status->id : null;
    }

    public function defaultId(): int
    {
        $status = DB::table('statuses')
            ->select('id')
            ->where('is_default', true)
            ->orderBy('sort_order')
            ->first();

        if ($status === null) {
            throw ValidationException::withMessages([
                'status' => 'Статус по умолчанию не найден.',
            ]);
        }

        return (int) $status->id;
    }

    public function ensureExists(int $statusId): void
    {
        $exists = DB::table('statuses')->where('id', $statusId)->exists();
        if (!$exists) {
            throw ValidationException::withMessages([
                'status' => 'Указанный статус отсутствует.',
            ]);
        }
    }

    public function slugById(int $statusId): string
    {
        $status = DB::table('statuses')
            ->select('slug')
            ->where('id', $statusId)
            ->first();

        if ($status === null) {
            throw ValidationException::withMessages([
                'status' => 'Статус не найден.',
            ]);
        }

        return (string) $status->slug;
    }
}
