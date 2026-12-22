<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DownloadHeaderSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2');

        $this->manager = User::factory()->create(['role' => 'manager']);
    }

    private function createDocument(string $fileName, string $content, string $path = 'archives/file'): Document
    {
        $document = Document::factory()->verified()->create([
            'file_path' => $path,
            'file_name' => $fileName,
        ]);

        Storage::disk('r2')->put($document->file_path, $content);

        return $document;
    }

    public function test_valid_pdf_png_and_jpeg_signatures_keep_download_and_view_behavior(): void
    {
        $this->actingAs($this->manager);

        $cases = [
            ['dokumen.pdf', "%PDF-1.7\nbody", 'application/pdf', 'archives/valid.pdf'],
            ['gambar.png', "\x89PNG\r\n\x1a\nrest", 'image/png', 'archives/valid.png'],
            ['foto.jpg', "\xFF\xD8\xFF\xE0rest", 'image/jpeg', 'archives/valid.jpg'],
        ];

        foreach ($cases as [$fileName, $content, $mime, $path]) {
            $document = $this->createDocument($fileName, $content, $path);

            $download = $this->get("/api/documents/{$document->id}/download");
            $download->assertStatus(200)
                ->assertHeader('content-type', $mime)
                ->assertHeader('x-content-type-options', 'nosniff');
            $this->assertStringStartsWith(
                'attachment;',
                (string) $download->headers->get('content-disposition')
            );

            $view = $this->get("/api/documents/{$document->id}/view");
            $view->assertStatus(200)
                ->assertHeader('content-type', $mime)
                ->assertHeader('x-content-type-options', 'nosniff');
            $this->assertStringStartsWith(
                'inline;',
                (string) $view->headers->get('content-disposition')
            );
        }
    }

    public function test_html_content_with_pdf_extension_is_not_detected_as_pdf(): void
    {
        $this->actingAs($this->manager);

        $document = $this->createDocument(
            'palsu.pdf',
            '<html><script>alert(1)</script></html>',
            'archives/fake.pdf'
        );

        $download = $this->get("/api/documents/{$document->id}/download");
        $download->assertStatus(200)
            ->assertHeader('content-type', 'application/octet-stream')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringStartsWith(
            'attachment;',
            (string) $download->headers->get('content-disposition')
        );

        $view = $this->get("/api/documents/{$document->id}/view");
        $view->assertStatus(200)
            ->assertHeader('content-type', 'application/octet-stream')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringStartsWith(
            'attachment;',
            (string) $view->headers->get('content-disposition')
        );
        $this->assertStringNotContainsString(
            'inline',
            (string) $view->headers->get('content-disposition')
        );
    }

    public function test_plain_text_with_pdf_extension_uses_octet_stream_and_attachment(): void
    {
        $this->actingAs($this->manager);

        $document = $this->createDocument(
            'teks.pdf',
            'PDF content here',
            'archives/plain.pdf'
        );

        $download = $this->get("/api/documents/{$document->id}/download");
        $download->assertStatus(200)
            ->assertHeader('content-type', 'application/octet-stream')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringStartsWith(
            'attachment;',
            (string) $download->headers->get('content-disposition')
        );

        $view = $this->get("/api/documents/{$document->id}/view");
        $view->assertStatus(200)
            ->assertHeader('content-type', 'application/octet-stream')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringNotContainsString(
            'inline',
            (string) $view->headers->get('content-disposition')
        );
    }

    public function test_magic_bytes_take_priority_over_file_extension(): void
    {
        $this->actingAs($this->manager);

        $png = $this->createDocument('gambar.pdf', "\x89PNG\r\n\x1a\nrest", 'archives/magic-png.pdf');
        $this->get("/api/documents/{$png->id}/download")
            ->assertStatus(200)
            ->assertHeader('content-type', 'image/png');

        $jpg = $this->createDocument('foto.pdf', "\xFF\xD8\xFF\xE0rest", 'archives/magic-jpg.pdf');
        $this->get("/api/documents/{$jpg->id}/download")
            ->assertStatus(200)
            ->assertHeader('content-type', 'image/jpeg');
    }

    public function test_download_unknown_content_and_extension_uses_octet_stream(): void
    {
        $this->actingAs($this->manager);

        $document = $this->createDocument('dokumen.bin', '<html><script>alert(1)</script></html>', 'archives/unknown.bin');

        $response = $this->get("/api/documents/{$document->id}/download");

        $response->assertStatus(200)
            ->assertHeader('content-type', 'application/octet-stream')
            ->assertHeader('x-content-type-options', 'nosniff');

        $this->assertStringContainsString(
            'attachment',
            (string) $response->headers->get('content-disposition')
        );
    }

    public function test_download_filename_and_headers_are_sanitized(): void
    {
        $this->actingAs($this->manager);

        $document = $this->createDocument(
            "../../evil\r\nX-Injected: 1\".pdf",
            "%PDF-1.4\nbody",
            'archives/evil.pdf'
        );

        $response = $this->get("/api/documents/{$document->id}/download");

        $response->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff');

        $disposition = (string) $response->headers->get('content-disposition');

        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertStringNotContainsString('..', $disposition);
        $this->assertStringContainsString('evil', $disposition);
        $this->assertFalse($response->headers->has('X-Injected'));

        $cacheControl = (string) $response->headers->get('cache-control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    public function test_view_forces_attachment_for_non_embeddable_untrusted_content(): void
    {
        $this->actingAs($this->manager);

        $document = $this->createDocument('halaman.html', '<script>alert(1)</script>', 'archives/evil.html');

        $response = $this->get("/api/documents/{$document->id}/view");

        $response->assertStatus(200)
            ->assertHeader('content-type', 'application/octet-stream')
            ->assertHeader('x-content-type-options', 'nosniff');

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertStringNotContainsString('inline', $disposition);
    }

    public function test_view_allows_inline_only_for_safe_media_types(): void
    {
        $this->actingAs($this->manager);

        $png = $this->createDocument('gambar.png', "\x89PNG\r\n\x1a\nrest", 'archives/inline.png');

        $response = $this->get("/api/documents/{$png->id}/view");

        $response->assertStatus(200)
            ->assertHeader('content-type', 'image/png');

        $this->assertStringStartsWith(
            'inline;',
            (string) $response->headers->get('content-disposition')
        );
    }

    public function test_pdf_download_keeps_existing_behavior(): void
    {
        $this->actingAs($this->manager);

        $document = $this->createDocument('my_document.pdf', "%PDF-1.4\nbody", 'archives/pdf.pdf');

        $response = $this->get("/api/documents/{$document->id}/download");

        $response->assertStatus(200)
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=my_document.pdf');
    }
}
