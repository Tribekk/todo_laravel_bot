<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_access_protected_endpoints(): void
    {
        $this->seed(StatusSeeder::class);

        $user = User::factory()->create();

        $this->actingAs($user);

        $this->getJson('/api/statuses')->assertOk();
        $this->getJson('/api/categories')->assertOk();
        $this->getJson('/api/tasks/board')->assertOk();
    }
}
