<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiInputValidationTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2');

        $this->manager = User::factory()->create(['role' => 'manager']);
    }

    public function test_documents_query_validation_rejects_invalid_values_with_422(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/documents?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/documents?per_page=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/documents?page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['page']);

        $this->getJson('/api/documents?date_from=bukan-tanggal')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date_from']);

        $this->getJson('/api/documents?date_from=2026-02-01&date_to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date_to']);
    }

    public function test_documents_query_accepts_valid_values_and_sort_allowlist_fallback(): void
    {
        $this->actingAs($this->manager);

        Document::factory()->create(['created_at' => now()->subDay()]);
        Document::factory()->create(['created_at' => now()]);

        $this->getJson('/api/documents?per_page=10&page=1&sort_by=created_at&sort_direction=desc')
            ->assertStatus(200);

        // Kolom sorting di luar allowlist tidak menjadi SQL mentah dan tetap aman.
        $this->getJson('/api/documents?sort_by=nama_kolom_tidak_ada&sort_direction=desc')
            ->assertStatus(200);

        $this->getJson('/api/documents?sort_by=created_at;drop%20table%20users&sort_direction=desc')
            ->assertStatus(200);

        $this->assertDatabaseHas('users', ['id' => $this->manager->id, 'role' => 'manager']);
    }

    public function test_trashed_documents_query_validation(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/documents/trashed?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/documents/trashed?per_page=10')
            ->assertStatus(200);
    }

    public function test_pending_verification_query_validation(): void
    {
        $qc = User::factory()->create(['role' => 'qc']);
        $this->actingAs($qc);

        $this->getJson('/api/documents/pending?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/documents/pending?per_page=10')
            ->assertStatus(200);
    }

    public function test_download_history_query_validation(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/documents/download-history?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/documents/download-history?start_date=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);

        $this->getJson('/api/documents/download-history?per_page=10')
            ->assertStatus(200);
    }

    public function test_notifications_query_validation(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/notifications?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/notifications?unread_only=maybe')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['unread_only']);

        $this->getJson('/api/notifications?unread_only=true&per_page=10')
            ->assertStatus(200);
    }

    public function test_users_query_validation_and_role_allowlist(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/users?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/users?role=superadmin')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->getJson('/api/users?role=uploader&per_page=10')
            ->assertStatus(200);
    }

    public function test_audit_log_endpoints_query_validation(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/audit-logs?start_date=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);

        $this->getJson('/api/audit-logs?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/audit-logs?start_date=2026-01-01&end_date=2026-01-31&per_page=10')
            ->assertStatus(200);

        $this->getJson('/api/audit-logs/statistics?end_date=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_date']);

        $this->getJson('/api/audit-logs/export?start_date=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);
    }

    public function test_report_query_validation(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/reports/dashboard?start_date=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);

        $this->getJson('/api/reports/qc-performance?per_page=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/reports/qc-performance?per_page=10&page=1')
            ->assertStatus(200);
    }

    public function test_backups_and_system_settings_query_validation(): void
    {
        $this->actingAs($this->manager);

        $this->getJson('/api/backups?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);

        $this->getJson('/api/system-settings?group[]=storage')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['group']);

        $this->getJson('/api/system-settings?group=storage')
            ->assertStatus(200);
    }

    public function test_restore_and_force_delete_reject_non_numeric_id_with_404(): void
    {
        $this->actingAs($this->manager);

        $this->postJson('/api/documents/abc/restore')
            ->assertStatus(404);

        $this->deleteJson('/api/documents/abc/force-delete')
            ->assertStatus(404);
    }
}
