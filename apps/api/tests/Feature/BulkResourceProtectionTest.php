<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BulkResourceProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2');

        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->uploader = User::factory()->create(['role' => 'uploader']);
    }

    private function tempZipFiles(): array
    {
        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            return [];
        }

        $files = glob($dir.DIRECTORY_SEPARATOR.'*.zip') ?: [];
        sort($files);

        return $files;
    }

    private function tempSourceFiles(): array
    {
        $files = glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'arsip-zip-*') ?: [];
        sort($files);

        return $files;
    }

    public function test_bulk_delete_within_limit_succeeds(): void
    {
        $this->actingAs($this->manager);

        $documents = Document::factory()->count(50)->rejected()->create();

        $response = $this->postJson('/api/documents/delete-multiple', [
            'ids' => $documents->pluck('id')->all(),
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('deleted_count', 50);

        $this->assertSame(50, Document::onlyTrashed()->count());
    }

    public function test_bulk_delete_over_limit_is_rejected(): void
    {
        $this->actingAs($this->manager);

        $response = $this->postJson('/api/documents/delete-multiple', [
            'ids' => range(1, 51),
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    public function test_bulk_download_over_limit_is_rejected(): void
    {
        $this->actingAs($this->manager);

        $response = $this->postJson('/api/documents/download-multiple', [
            'ids' => range(1, 51),
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    public function test_bulk_action_rejects_invalid_types_and_empty_input(): void
    {
        $this->actingAs($this->manager);

        $this->postJson('/api/documents/delete-multiple', ['ids' => ['abc', 1.5, null]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids.0', 'ids.1', 'ids.2']);

        $this->postJson('/api/documents/delete-multiple', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);

        $this->postJson('/api/documents/delete-multiple', ['ids' => [0, -1]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ids.0', 'ids.1']);
    }

    public function test_bulk_action_rejects_duplicate_ids(): void
    {
        $this->actingAs($this->manager);

        $document = Document::factory()->rejected()->create();

        $response = $this->postJson('/api/documents/delete-multiple', [
            'ids' => [$document->id, $document->id],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ids.0']);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'deleted_at' => null,
        ]);
    }

    public function test_bulk_download_within_limit_and_zip_cleanup_on_success(): void
    {
        $this->actingAs($this->manager);

        $doc1 = Document::factory()->verified()->create([
            'file_path' => 'archives/doc1.pdf',
            'file_name' => 'doc1.pdf',
        ]);
        $doc2 = Document::factory()->verified()->create([
            'file_path' => 'archives/doc2.pdf',
            'file_name' => 'doc2.pdf',
        ]);

        Storage::disk('r2')->put($doc1->file_path, '%PDF-1.4 Content Doc 1');
        Storage::disk('r2')->put($doc2->file_path, '%PDF-1.4 Content Doc 2');

        $beforeZips = $this->tempZipFiles();
        $beforeSources = $this->tempSourceFiles();

        $response = $this->postJson('/api/documents/download-multiple', [
            'ids' => [$doc1->id, $doc2->id],
        ]);

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/zip');

        $content = $response->streamedContent();
        $this->assertNotFalse($content);
        $this->assertStringStartsWith('PK', $content);

        $this->assertSame($beforeZips, $this->tempZipFiles());
        $this->assertSame($beforeSources, $this->tempSourceFiles());
    }

    public function test_bulk_download_over_size_limit_is_rejected_without_temp_files(): void
    {
        $this->actingAs($this->manager);

        $document = Document::factory()->verified()->create([
            'file_path' => 'archives/large.pdf',
            'file_name' => 'large.pdf',
            'file_size' => (200 * 1024 * 1024) + 1,
        ]);

        Storage::disk('r2')->put($document->file_path, '%PDF-1.4 tiny file');

        $beforeZips = $this->tempZipFiles();
        $beforeSources = $this->tempSourceFiles();

        $response = $this->postJson('/api/documents/download-multiple', [
            'ids' => [$document->id],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);

        $this->assertSame($beforeZips, $this->tempZipFiles());
        $this->assertSame($beforeSources, $this->tempSourceFiles());
    }

    public function test_bulk_download_authorization_failure_leaves_no_temp_files(): void
    {
        $otherUploader = User::factory()->create(['role' => 'uploader']);
        $document = Document::factory()->pending()->create([
            'uploaded_by' => $otherUploader->id,
            'file_path' => 'archives/private.pdf',
            'file_name' => 'private.pdf',
        ]);

        Storage::disk('r2')->put($document->file_path, 'Private content');

        $beforeZips = $this->tempZipFiles();
        $beforeSources = $this->tempSourceFiles();

        $response = $this->actingAs($this->uploader)
            ->postJson('/api/documents/download-multiple', [
                'ids' => [$document->id],
            ]);

        $response->assertStatus(403);
        $this->assertSame($beforeZips, $this->tempZipFiles());
        $this->assertSame($beforeSources, $this->tempSourceFiles());
    }
}
