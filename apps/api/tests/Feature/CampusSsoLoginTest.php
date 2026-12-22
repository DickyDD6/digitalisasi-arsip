<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CampusSsoLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.campus_sso.url' => 'https://unpas.dev/api/sso/login',
            'services.campus_sso.api_key' => 'test-api-key',
            'services.campus_sso.timeout' => 5,
            'services.campus_sso.username_field' => 'username',
            'services.campus_sso.password_field' => 'password',
            'services.campus_sso.auto_create' => false,
            'services.campus_sso.default_role' => 'uploader',
        ]);
    }

    public function test_successful_sso_login_authenticates_existing_user(): void
    {
        $user = User::factory()->create([
            'name' => 'Budi Kampus',
            'email' => 'budi@unpas.ac.id',
        ]);

        Http::fake([
            'unpas.dev/api/sso/login' => Http::response([
                'success' => true,
                'data' => [
                    'user' => [
                        'name' => 'Budi Kampus',
                        'email' => 'Budi@Unpas.ac.id',
                        'nip' => '1234567890',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'budi@unpas.ac.id',
            'password' => 'rahasia-kampus',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Login berhasil.')
            ->assertJsonPath('data.user.email', 'budi@unpas.ac.id');

        $this->assertAuthenticatedAs($user);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://unpas.dev/api/sso/login'
                && $request->hasHeader('X-API-Key', 'test-api-key')
                && $request['username'] === 'budi@unpas.ac.id'
                && $request['password'] === 'rahasia-kampus';
        });
    }

    public function test_invalid_sso_credentials_return_422_and_record_attempt(): void
    {
        Http::fake([
            'unpas.dev/api/sso/login' => Http::response([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401),
        ]);

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'salah@unpas.ac.id',
            'password' => 'salah',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Username atau password SSO salah.')
            ->assertJsonStructure(['remaining_attempts']);

        $this->assertGuest();
        $this->assertDatabaseHas('login_attempts', [
            'email' => 'salah@unpas.ac.id',
        ]);
    }

    public function test_sso_user_not_registered_is_rejected_by_default(): void
    {
        Http::fake([
            'unpas.dev/api/sso/login' => Http::response([
                'success' => true,
                'data' => [
                    'user' => [
                        'name' => 'Pengguna Baru',
                        'email' => 'baru@unpas.ac.id',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'baru@unpas.ac.id',
            'password' => 'rahasia',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Akun SSO Anda belum terdaftar di sistem. Hubungi Manager untuk mendaftarkan akun.');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'baru@unpas.ac.id']);
    }

    public function test_sso_can_auto_create_user_when_enabled(): void
    {
        config(['services.campus_sso.auto_create' => true]);

        Http::fake([
            'unpas.dev/api/sso/login' => Http::response([
                'success' => true,
                'data' => [
                    'user' => [
                        'name' => 'Pengguna Baru',
                        'email' => 'baru@unpas.ac.id',
                        'nip' => '999888777',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'baru@unpas.ac.id',
            'password' => 'rahasia',
        ]);

        $response->assertStatus(200);

        $user = User::where('email', 'baru@unpas.ac.id')->first();
        $this->assertNotNull($user);
        $this->assertSame(UserRole::UPLOADER, $user->role);
        $this->assertSame('999888777', $user->nip);
        $this->assertAuthenticatedAs($user);
    }

    public function test_rejected_api_key_returns_503_not_invalid_credentials(): void
    {
        Http::fake([
            'unpas.dev/api/sso/login' => Http::response([
                'success' => false,
                'message' => 'Unauthorized. Invalid or missing API Key.',
            ], 401),
        ]);

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'budi@unpas.ac.id',
            'password' => 'rahasia',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('message', 'API key SSO kampus ditolak. Hubungi administrator untuk memeriksa konfigurasi.');

        $this->assertDatabaseCount('login_attempts', 0);
    }

    public function test_unreachable_sso_returns_503(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'budi@unpas.ac.id',
            'password' => 'rahasia',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('message', 'Layanan SSO kampus tidak dapat dihubungi. Coba lagi beberapa saat.');
    }

    public function test_missing_api_key_returns_503_without_calling_sso(): void
    {
        config(['services.campus_sso.api_key' => null]);
        Http::fake();

        $response = $this->postJson('/api/auth/sso-login', [
            'username' => 'budi@unpas.ac.id',
            'password' => 'rahasia',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('message', 'Login SSO kampus belum dikonfigurasi. Hubungi administrator.');

        Http::assertNothingSent();
    }

    public function test_validation_requires_username_and_password(): void
    {
        $response = $this->postJson('/api/auth/sso-login', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['username', 'password']);
    }
}
