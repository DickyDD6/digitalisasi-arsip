<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\Prodi;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_debug_r2_route_is_not_registered(): void
    {
        $this->getJson('/api/test-r2')->assertNotFound();
    }

    public function test_cors_rejects_trycloudflare_origin_and_allows_local_dashboard(): void
    {
        $allowed = config('cors.allowed_origins');

        $this->assertNotContains('https://*.trycloudflare.com', $allowed);
        $this->assertNotContains('', $allowed);

        $this->getJson('/api/auth/me', ['Origin' => 'https://abc.trycloudflare.com'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->getJson('/api/auth/me', ['Origin' => 'http://localhost:3000'])
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    }

    public function test_api_responses_include_security_headers(): void
    {
        $this->getJson('/api/auth/me')
            ->assertStatus(401)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        $user = User::factory()->create(['role' => UserRole::SBAP]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_swagger_documentation_is_disabled_in_production(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->get('/api/documentation')->assertNotFound();
            $this->get('/docs')->assertNotFound();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_check_email_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/check-email', [
                'email' => 'rate-limit-probe@example.com',
            ])->assertStatus(200);
        }

        $this->postJson('/api/auth/check-email', [
            'email' => 'rate-limit-probe@example.com',
        ])->assertStatus(429);
    }

    public function test_csrf_token_endpoint_is_rate_limited(): void
    {
        $headers = [
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ];

        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/auth/csrf-token', $headers)->assertStatus(200);
        }

        $this->getJson('/api/auth/csrf-token', $headers)->assertStatus(429);
    }

    public function test_upload_authorization_runs_before_validation(): void
    {
        $sbap = User::factory()->create(['role' => UserRole::SBAP]);
        $uploader = User::factory()->create(['role' => UserRole::UPLOADER]);

        $this->actingAs($sbap, 'sanctum')
            ->postJson('/api/documents', [])
            ->assertStatus(403);

        $this->actingAs($uploader, 'sanctum')
            ->postJson('/api/documents', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document_type', 'file', 'prodi']);
    }

    public function test_document_update_authorization_runs_before_validation(): void
    {
        $qc = User::factory()->create(['role' => UserRole::QC]);
        $uploader = User::factory()->create(['role' => UserRole::UPLOADER]);
        $otherUploader = User::factory()->create(['role' => UserRole::UPLOADER]);

        $ownDocument = Document::factory()->rejected()->create([
            'uploaded_by' => $uploader->id,
        ]);

        $otherDocument = Document::factory()->rejected()->create([
            'uploaded_by' => $otherUploader->id,
        ]);

        $this->actingAs($qc, 'sanctum')
            ->putJson("/api/documents/{$ownDocument->id}", ['prodi' => 'invalid'])
            ->assertStatus(403);

        $this->actingAs($uploader, 'sanctum')
            ->putJson("/api/documents/{$otherDocument->id}", ['prodi' => 'invalid'])
            ->assertStatus(403);

        $this->actingAs($uploader, 'sanctum')
            ->putJson("/api/documents/{$ownDocument->id}", ['prodi' => 'invalid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['prodi']);
    }

    public function test_document_verify_authorization_runs_before_validation(): void
    {
        $uploader = User::factory()->create(['role' => UserRole::UPLOADER]);
        $qc = User::factory()->create(['role' => UserRole::QC]);

        $document = Document::factory()->create([
            'status' => DocumentStatus::PENDING->value,
            'document_type' => DocumentType::TRANSKRIP->value,
            'prodi' => Prodi::INFORMATIKA->value,
            'uploaded_by' => $uploader->id,
        ]);

        $this->actingAs($uploader, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", ['status' => 'invalid'])
            ->assertStatus(403);

        $this->actingAs($qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", ['status' => 'invalid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }
}
