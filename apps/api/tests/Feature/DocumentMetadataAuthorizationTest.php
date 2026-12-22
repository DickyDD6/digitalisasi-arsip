<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Authorization matrix for document metadata detail (GET /api/documents/{id}).
 *
 * Business rules:
 * - Uploader may only view metadata of their own documents, for all statuses.
 * - Manager and QC may view all documents, for all statuses.
 * - SBAP may only view verified documents.
 * - A 403 response must not include document metadata.
 */
class DocumentMetadataAuthorizationTest extends TestCase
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

        Storage::fake('r2');

        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->uploader = User::factory()->create(['role' => 'uploader']);
        $this->otherUploader = User::factory()->create(['role' => 'uploader']);
        $this->qc = User::factory()->create(['role' => 'qc']);
        $this->sbap = User::factory()->create(['role' => 'sbap']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function statusProvider(): array
    {
        return [
            'pending' => ['pending'],
            'verified' => ['verified'],
            'rejected' => ['rejected'],
        ];
    }

    protected function createDocumentWithStatus(string $status, int $uploadedBy): Document
    {
        $factory = Document::factory();

        $document = match ($status) {
            'pending' => $factory->pending()->create(['uploaded_by' => $uploadedBy]),
            'verified' => $factory->verified()->create(['uploaded_by' => $uploadedBy]),
            'rejected' => $factory->rejected()->create(['uploaded_by' => $uploadedBy]),
            default => throw new \InvalidArgumentException("Unknown status: {$status}"),
        };

        return $document;
    }

    protected function assertForbiddenWithoutMetadataLeak(string $responseContent, Document $document): void
    {
        foreach ([$document->file_name, $document->npm, $document->uploader->name, $document->verification_note] as $value) {
            if (is_string($value) && $value !== '') {
                $this->assertStringNotContainsString($value, $responseContent);
            }
        }
    }

    public function test_unauthenticated_user_cannot_view_document_detail(): void
    {
        $document = $this->createDocumentWithStatus('pending', $this->uploader->id);

        $this->getJson("/api/documents/{$document->id}")
            ->assertStatus(401)
            ->assertJsonMissingPath('data');
    }

    #[DataProvider('statusProvider')]
    public function test_uploader_can_view_own_document_detail_for_all_statuses(string $status): void
    {
        $document = $this->createDocumentWithStatus($status, $this->uploader->id);

        $response = $this->actingAs($this->uploader, 'sanctum')
            ->getJson("/api/documents/{$document->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $document->id)
            ->assertJsonPath('data.file_name', $document->file_name);
    }

    #[DataProvider('statusProvider')]
    public function test_uploader_cannot_view_other_uploader_document_detail_for_all_statuses(string $status): void
    {
        $document = $this->createDocumentWithStatus($status, $this->otherUploader->id);

        $response = $this->actingAs($this->uploader, 'sanctum')
            ->getJson("/api/documents/{$document->id}");

        $response->assertStatus(403)
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('file_name');

        $this->assertForbiddenWithoutMetadataLeak($response->getContent(), $document);
    }

    #[DataProvider('statusProvider')]
    public function test_manager_can_view_any_document_detail(string $status): void
    {
        $document = $this->createDocumentWithStatus($status, $this->otherUploader->id);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $document->id);
    }

    #[DataProvider('statusProvider')]
    public function test_qc_can_view_any_document_detail(string $status): void
    {
        $document = $this->createDocumentWithStatus($status, $this->otherUploader->id);

        $this->actingAs($this->qc, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $document->id);
    }

    public function test_sbap_can_view_verified_document_detail(): void
    {
        $document = $this->createDocumentWithStatus('verified', $this->uploader->id);

        $this->actingAs($this->sbap, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $document->id)
            ->assertJsonPath('data.status', DocumentStatus::VERIFIED->label());
    }

    public function test_sbap_cannot_view_pending_document_detail(): void
    {
        $document = $this->createDocumentWithStatus('pending', $this->uploader->id);

        $response = $this->actingAs($this->sbap, 'sanctum')
            ->getJson("/api/documents/{$document->id}");

        $response->assertStatus(403)
            ->assertJsonMissingPath('data');

        $this->assertForbiddenWithoutMetadataLeak($response->getContent(), $document);
    }

    public function test_sbap_cannot_view_rejected_document_detail(): void
    {
        $document = $this->createDocumentWithStatus('rejected', $this->uploader->id);

        $response = $this->actingAs($this->sbap, 'sanctum')
            ->getJson("/api/documents/{$document->id}");

        $response->assertStatus(403)
            ->assertJsonMissingPath('data');

        $this->assertForbiddenWithoutMetadataLeak($response->getContent(), $document);
    }
}
