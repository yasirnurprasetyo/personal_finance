<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function spaHeaders(): array
    {
        return [
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000',
        ];
    }

    public function test_csrf_cookie_endpoint_sets_xsrf_cookie(): void
    {
        $response = $this->withHeaders($this->spaHeaders())
            ->get('/sanctum/csrf-cookie');

        $response->assertNoContent();
        $response->assertCookie('XSRF-TOKEN');
    }

    public function test_user_can_register_with_uuid_and_establish_session(): void
    {
        $response = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/register', [
                'name' => 'Budi Santoso',
                'email' => 'Budi@Example.com',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'user' => ['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at'],
            ])
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');

        $userId = (string) $response->json('user.id');
        $this->assertTrue(Str::isUuid($userId));

        $user = User::query()->where('email', 'budi@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'terdaftar@example.com',
        ]);

        $response = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/register', [
                'name' => 'Pengguna Baru',
                'email' => 'terdaftar@example.com',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_can_login_and_retrieve_authenticated_user(): void
    {
        $user = User::factory()->create([
            'email' => 'andi@example.com',
            'password' => 'password123',
        ]);

        $loginResponse = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'andi@example.com',
                'password' => 'password123',
            ]);

        $loginResponse->assertOk()
            ->assertJson([
                'message' => 'Login berhasil.',
                'user' => [
                    'id' => $user->id,
                    'email' => 'andi@example.com',
                ],
            ])
            ->assertJsonMissingPath('user.password');

        $this->assertAuthenticatedAs($user);

        $userResponse = $this->withHeaders($this->spaHeaders())
            ->getJson('/api/user');

        $userResponse->assertOk()
            ->assertJson([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => 'andi@example.com',
                ],
            ])
            ->assertJsonMissingPath('user.password');
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'salah@example.com',
            'password' => 'password-benar',
        ]);

        $response = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'salah@example.com',
                'password' => 'password-salah',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    public function test_unauthenticated_requests_to_protected_endpoints_are_rejected(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->withHeaders($this->spaHeaders())->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_logout_invalidates_session_and_rejects_subsequent_user_request(): void
    {
        $user = User::factory()->create([
            'email' => 'keluar@example.com',
            'password' => 'password123',
        ]);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'keluar@example.com',
                'password' => 'password123',
            ])
            ->assertOk();

        $this->assertAuthenticatedAs($user);

        $logoutResponse = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/logout');

        $logoutResponse->assertOk()
            ->assertJson(['message' => 'Logout berhasil.']);

        $this->assertGuest();

        $this->withHeaders($this->spaHeaders())
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        User::factory()->create([
            'email' => 'throttle@example.com',
            'password' => 'password-benar',
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withHeaders($this->spaHeaders())
                ->postJson('/api/login', [
                    'email' => 'throttle@example.com',
                    'password' => 'salah',
                ])
                ->assertUnprocessable();
        }

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/login', [
                'email' => 'throttle@example.com',
                'password' => 'salah',
            ])
            ->assertTooManyRequests();
    }
}
