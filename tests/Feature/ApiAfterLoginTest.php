<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAfterLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_authenticated_via_login_can_access_api(): void
    {
        $this->seed(StatusSeeder::class);

        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->getJson('/api/statuses')->assertOk();
    }
}
