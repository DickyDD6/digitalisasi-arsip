<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportR2DocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('r2');

        $files = (array) config('r2_import.files');
        foreach (array_keys($files) as $path) {
            Storage::disk('r2')->put($path, '%PDF-1.4 dummy');
        }

        User::factory()->create();
    }

    public function test_command_creates_records_for_configured_r2_files_without_touching_r2(): void
    {
        $files = array_keys((array) config('r2_import.files'));

        $this->artisan('documents:import-r2')
            ->assertExitCode(0);

        $this->assertSame(count($files), Document::count());

        foreach ($files as $path) {
            $this->assertDatabaseHas('documents', [
                'file_path' => $path,
                'uploaded_by' => 1,
                'status' => DocumentStatus::PENDING->value,
            ]);
            Storage::disk('r2')->assertExists($path);
        }

        $this->assertSame(0, Document::whereNull('duplicate_key')->count());
        $this->assertSame(count($files), Document::distinct()->count('duplicate_key'));
    }

    public function test_command_is_idempotent_and_skips_existing_records(): void
    {
        $this->artisan('documents:import-r2')->assertExitCode(0);
        $countAfterFirst = Document::count();

        $this->artisan('documents:import-r2')->assertExitCode(0);
        $this->assertSame($countAfterFirst, Document::count());
    }

    public function test_dry_run_does_not_write_to_database(): void
    {
        $this->artisan('documents:import-r2', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(0, Document::count());
    }
}
