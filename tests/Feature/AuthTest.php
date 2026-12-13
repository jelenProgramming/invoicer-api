<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_user_and_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'David',
            'email' => 'david@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('user.email', 'david@example.com');
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_register_rejects_taken_email(): void
    {
        User::factory()->create(['email' => 'david@example.com']);

        $response = $this->postJson('/api/register', [
            'name' => 'Someone else',
            'email' => 'david@example.com',
            'password' => 'secret123',
        ]);

        $response->assertStatus(422);
    }

    public function test_login_and_use_the_token(): void
    {
        User::factory()->create(['email' => 'david@example.com', 'password' => 'secret123']);

        $login = $this->postJson('/api/login', ['email' => 'david@example.com', 'password' => 'secret123']);
        $login->assertOk();
        $token = $login->json('token');

        $me = $this->withToken($token)->getJson('/api/me');
        $me->assertOk();
        $me->assertJsonPath('email', 'david@example.com');
    }

    public function test_login_with_wrong_password_fails(): void
    {
        User::factory()->create(['email' => 'david@example.com', 'password' => 'secret123']);

        $response = $this->postJson('/api/login', ['email' => 'david@example.com', 'password' => 'wrong']);

        $response->assertStatus(422);
    }

    public function test_routes_need_a_token(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
        $this->getJson('/api/clients')->assertStatus(401);
        $this->getJson('/api/invoices')->assertStatus(401);
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertSame(0, $user->tokens()->count()); // token row is gone from the db
    }
}
