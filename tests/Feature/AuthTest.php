<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum chỉ bật phiên đăng nhập cho request đến từ chính trang web của ta.
        $this->withHeader('Origin', config('app.url'));
    }

    public function test_a_visitor_can_register_and_is_logged_in(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Tín',
            'email' => 'Tin@Example.com',
            'password' => 'mat-khau-dai',
        ])->assertCreated()->assertJsonPath('email', 'tin@example.com');

        $this->getJson('/api/me')->assertOk()->assertJsonPath('shops', []);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'sai'])
            ->assertUnprocessable();

        $this->assertGuest('web');
    }

    public function test_login_is_blocked_after_five_wrong_attempts(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'sai']);
        }

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();
    }

    public function test_login_then_logout(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->assertAuthenticatedAs($user, 'web');

        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_guests_cannot_read_private_data(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }
}
