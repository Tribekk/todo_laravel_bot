<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class TelegramAccountService
{
    public function upsert(int $userId, array $profile): void
    {
        $data = [
            'user_id' => $userId,
            'telegram_id' => (int) $profile['id'],
            'username' => $profile['username'] ?? null,
            'first_name' => $profile['first_name'] ?? null,
            'last_name' => $profile['last_name'] ?? null,
            'meta' => json_encode($profile),
            'updated_at' => now(),
        ];

        $exists = DB::table('telegram_accounts')->where('telegram_id', $data['telegram_id'])->first();

        if ($exists) {
            DB::table('telegram_accounts')->where('id', $exists->id)->update($data);
        } else {
            $data['created_at'] = now();
            DB::table('telegram_accounts')->insert($data);
        }
    }

    public function findUserIdByTelegram(int $telegramId): ?int
    {
        $record = DB::table('telegram_accounts')
            ->select('user_id')
            ->where('telegram_id', $telegramId)
            ->first();

        return $record?->user_id ? (int) $record->user_id : null;
    }
}
