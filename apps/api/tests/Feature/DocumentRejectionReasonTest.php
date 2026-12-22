<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Batch 2 (BD-02): QC must provide a rejection reason when rejecting a document.
 *
 * Rules:
 * - Rejecting requires verification_note (non-null, non-empty, not whitespace only).
 * - Invalid rejection does not change document status or write audit/notification.
 * - Approving still works without verification_note.
 * - Uploader cannot verify/reject or change verification_note via document update.
 * - Uploader can read the note only on their own document.
 */
class DocumentRejectionReasonTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected User $uploader;

    protected User $otherUploader;

    protected User $qc;

    protected User $sbap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->uploader = User::factory()->create(['role' => 'uploader']);
        $this->otherUploader = User::factory()->create(['role' => 'uploader']);
        $this->qc = User::factory()->create(['role' => 'qc']);
        $this->sbap = User::factory()->create(['role' => 'sbap']);
    }

    protected function pendingDocument(int $uploadedBy): Document
    {
        return Document::factory()->pending()->create([
            'uploaded_by' => $uploadedBy,
            'document_type' => 'nilai',
            'prodi' => 'Teknik Informatika',
        ]);
    }

    protected function assertDocumentStillPending(Document $document): void
    {
        $document->refresh();

        $this->assertEquals(DocumentStatus::PENDING->value, $document->status->value);
        $this->assertNull($document->verified_by);
        $this->assertNull($document->verified_at);
        $this->assertNull($document->verification_note);
        $this->assertSame(0, AuditLog::where('model_id', $document->id)
            ->whereIn('action', ['verify_document', 'reject_document'])
            ->count());
        $this->assertSame(0, Notification::where('user_id', $document->uploaded_by)->count());
    }

    // ------------------------------------------------------------------
    // A. Rejection validation
    // ------------------------------------------------------------------

    public function test_qc_can_reject_document_with_valid_reason(): void
    {
        $document = $this->pendingDocument($this->uploader->id);
        $reason = 'Stempel dekanat pada lembar kedua buram, mohon scan ulang.';

        $response = $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => $reason,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Dokumen ditolak.')
            ->assertJsonPath('data.status', 'Tidak Terverifikasi')
            ->assertJsonPath('data.verification_note', $reason);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'tidak terverifikasi',
            'verification_note' => $reason,
            'verified_by' => $this->qc->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->qc->id,
            'action' => 'reject_document',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->uploader->id,
            'title' => 'Dokumen Ditolak',
        ]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidRejectionPayloadProvider(): array
    {
        return [
            'missing verification_note' => [['status' => 'tidak terverifikasi']],
            'null verification_note' => [['status' => 'tidak terverifikasi', 'verification_note' => null]],
            'empty string' => [['status' => 'tidak terverifikasi', 'verification_note' => '']],
            'whitespace only' => [['status' => 'tidak terverifikasi', 'verification_note' => '   ']],
            'tabs and newlines only' => [['status' => 'tidak terverifikasi', 'verification_note' => " \t\n "]],
        ];
    }

    #[DataProvider('invalidRejectionPayloadProvider')]
    public function test_qc_cannot_reject_document_without_valid_reason(array $payload): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $response = $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", $payload);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Alasan penolakan wajib diisi.')
            ->assertJsonValidationErrors(['verification_note']);

        $this->assertDocumentStillPending($document);
    }

    public function test_qc_cannot_reject_with_reason_over_500_characters(): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $response = $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => str_repeat('a', 501),
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['verification_note']);

        $this->assertDocumentStillPending($document);
    }

    // ------------------------------------------------------------------
    // B. Approval behavior is unchanged
    // ------------------------------------------------------------------

    public function test_qc_can_approve_document_without_note(): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $response = $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'terverifikasi',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'Dokumen berhasil diverifikasi.')
            ->assertJsonPath('data.status', 'Terverifikasi')
            ->assertJsonPath('data.verification_note', null);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'terverifikasi',
            'verification_note' => null,
            'verified_by' => $this->qc->id,
        ]);
    }

    public function test_qc_can_approve_document_with_optional_note(): void
    {
        $document = $this->pendingDocument($this->uploader->id);
        $note = 'Dokumen sesuai standar.';

        $response = $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'terverifikasi',
                'verification_note' => $note,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'Terverifikasi')
            ->assertJsonPath('data.verification_note', $note);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'terverifikasi',
            'verification_note' => $note,
        ]);
    }

    public function test_qc_can_approve_document_with_null_note(): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $response = $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'terverifikasi',
                'verification_note' => null,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'Terverifikasi')
            ->assertJsonPath('data.verification_note', null);
    }

    public function test_manager_must_also_provide_reason_when_rejecting(): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $this->actingAs($this->manager, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['verification_note']);

        $this->assertDocumentStillPending($document);

        $this->actingAs($this->manager, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => 'Perlu perbaikan metadata.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.verification_note', 'Perlu perbaikan metadata.');
    }

    // ------------------------------------------------------------------
    // C. Authorization and data integrity
    // ------------------------------------------------------------------

    public function test_uploader_cannot_approve_or_reject_document(): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $this->actingAs($this->uploader, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'terverifikasi',
            ])
            ->assertStatus(403);

        $this->actingAs($this->uploader, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => 'Alasan palsu.',
            ])
            ->assertStatus(403);

        $this->assertDocumentStillPending($document);
    }

    public function test_sbap_cannot_approve_or_reject_document(): void
    {
        $document = $this->pendingDocument($this->uploader->id);

        $this->actingAs($this->sbap, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'terverifikasi',
            ])
            ->assertStatus(403);

        $this->actingAs($this->sbap, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => 'Alasan.',
            ])
            ->assertStatus(403);

        $this->assertDocumentStillPending($document);
    }

    public function test_uploader_cannot_change_verification_note_via_update_document(): void
    {
        $document = Document::factory()->rejected()->create([
            'uploaded_by' => $this->uploader->id,
            'document_type' => 'nilai',
            'prodi' => 'Teknik Informatika',
            'verification_note' => 'Alasan asli dari QC.',
        ]);

        $response = $this->actingAs($this->uploader, 'sanctum')
            ->putJson("/api/documents/{$document->id}", [
                'prodi' => 'Teknologi Pangan',
                'verification_note' => 'Catatan manipulasi uploader.',
            ]);

        $response->assertStatus(200);

        $document->refresh();
        $this->assertNotEquals('Catatan manipulasi uploader.', $document->verification_note);
        $this->assertNull($document->verification_note);
        $this->assertEquals('menunggu verifikasi', $document->status->value);
        $this->assertDatabaseMissing('documents', [
            'id' => $document->id,
            'verification_note' => 'Catatan manipulasi uploader.',
        ]);
    }

    public function test_uploader_can_view_rejection_note_on_own_document(): void
    {
        $document = $this->pendingDocument($this->uploader->id);
        $reason = 'Scan tidak jelas.';

        $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => $reason,
            ])->assertStatus(200);

        $this->actingAs($this->uploader, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'Tidak Terverifikasi')
            ->assertJsonPath('data.verification_note', $reason);
    }

    public function test_uploader_cannot_view_other_uploader_rejection_note(): void
    {
        $document = $this->pendingDocument($this->otherUploader->id);
        $reason = 'Alasan rahasia uploader lain.';

        $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => $reason,
            ])->assertStatus(200);

        $response = $this->actingAs($this->uploader, 'sanctum')
            ->getJson("/api/documents/{$document->id}");

        $response->assertStatus(403)
            ->assertJsonMissingPath('data');

        $this->assertStringNotContainsString($reason, $response->getContent());
    }

    public function test_qc_and_manager_can_view_rejection_note_detail(): void
    {
        $document = $this->pendingDocument($this->uploader->id);
        $reason = 'Metadata tidak sesuai.';

        $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => $reason,
            ])->assertStatus(200);

        $this->actingAs($this->qc, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.verification_note', $reason);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.verification_note', $reason);
    }

    public function test_sbap_cannot_view_rejected_document_note(): void
    {
        $document = $this->pendingDocument($this->uploader->id);
        $reason = 'Alasan penolakan yang tidak boleh terlihat SBAP.';

        $this->actingAs($this->qc, 'sanctum')
            ->patchJson("/api/documents/{$document->id}/verify", [
                'status' => 'tidak terverifikasi',
                'verification_note' => $reason,
            ])->assertStatus(200);

        $response = $this->actingAs($this->sbap, 'sanctum')
            ->getJson("/api/documents/{$document->id}");

        $response->assertStatus(403)
            ->assertJsonMissingPath('data');

        $this->assertStringNotContainsString($reason, $response->getContent());
    }
}
