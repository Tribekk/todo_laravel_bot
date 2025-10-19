<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TelegramLinkService
{
    public function createLink(int $userId, int $ttlMinutes = 15): array
    {
        $token = Str::upper(Str::random(6));
        $expiresAt = now()->addMinutes($ttlMinutes);

        DB::table('telegram_links')->insert([
            'user_id' => $userId,
            'token' => $token,
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->toDateTimeString(),
        ];
    }

    public function consume(string $token): array
    {
        $link = DB::table('telegram_links')
            ->where('token', $token)
            ->whereNull('consumed_at')
            ->orderByDesc('created_at')
            ->first();

        if ($link === null) {
            throw ValidationException::withMessages([
                'token' => 'Код не найден или уже использован.',
            ]);
        }

        if (now()->greaterThan(Carbon::parse($link->expires_at))) {
            throw ValidationException::withMessages([
                'token' => 'Код истёк, запросите новый.',
            ]);
        }

        DB::table('telegram_links')
            ->where('id', $link->id)
            ->update([
                'consumed_at' => now(),
                'updated_at' => now(),
            ]);

        return (array) $link;
    }
}
