<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;

class StatusSeeder extends Seeder
{
    public function run(): void
    {
        $now = Date::now();

        DB::table('statuses')->upsert([
            [
                'slug' => 'todo',
                'name' => 'К выполнению',
                'color' => '#64748b',
                'sort_order' => 10,
                'is_default' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'in_progress',
                'name' => 'В процессе',
                'color' => '#f97316',
                'sort_order' => 20,
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'done',
                'name' => 'Выполнено',
                'color' => '#10b981',
                'sort_order' => 30,
                'is_default' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['slug'], ['name', 'color', 'sort_order', 'is_default', 'updated_at']);
    }
}
