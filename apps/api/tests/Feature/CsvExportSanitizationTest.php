<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\ModelType;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\CsvSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsvExportSanitizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_sanitizer_neutralizes_formula_characters_without_touching_normal_values(): void
    {
        $this->assertSame("'=SUM(A1:A2)", CsvSanitizer::cell('=SUM(A1:A2)'));
        $this->assertSame("'+cmd|' /C calc'!A0", CsvSanitizer::cell('+cmd|' . "'" . ' /C calc' . "'" . '!A0'));
        $this->assertSame("'-2+3", CsvSanitizer::cell('-2+3'));
        $this->assertSame("'@SUM(1,2)", CsvSanitizer::cell('@SUM(1,2)'));
        $this->assertSame("'\t=1+1", CsvSanitizer::cell("\t=1+1"));
        $this->assertSame("'\r=1+1", CsvSanitizer::cell("\r=1+1"));
        $this->assertSame("'\n=1+1", CsvSanitizer::cell("\n=1+1"));
        $this->assertSame("'  =1+1", CsvSanitizer::cell('  =1+1'));

        $this->assertSame('Dokumen biasa', CsvSanitizer::cell('Dokumen biasa'));
        $this->assertSame('', CsvSanitizer::cell(''));
        $this->assertSame(123, CsvSanitizer::cell(123));
        $this->assertNull(CsvSanitizer::cell(null));
        $this->assertSame("'=1", CsvSanitizer::row(['=1', 'aman'])[0]);
        $this->assertSame('aman', CsvSanitizer::row(['=1', 'aman'])[1]);
    }

    public function test_audit_log_csv_export_sanitizes_user_controlled_values_without_changing_database(): void
    {
        $user = User::factory()->create([
            'role' => 'manager',
            'name' => '=1+1',
        ]);

        $this->actingAs($user);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditAction::UPLOAD_DOCUMENT->value,
            'model_type' => ModelType::DOCUMENT->value,
            'model_id' => 10,
            'description' => '@SUM(1,2)',
            'metadata' => ['file_name' => '-2+3.pdf'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test Agent',
        ]);

        $response = $this->getJson('/api/audit-logs/export');

        $response->assertStatus(200);
        $content = $response->streamedContent();
        $this->assertNotFalse($content);

        $this->assertStringContainsString("'=1+1", $content);
        $this->assertStringContainsString("'@SUM(1,2)", $content);
        $this->assertStringContainsString("'-2+3.pdf", $content);

        // Data asli di database tidak ikut diubah.
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => '=1+1']);
        $this->assertDatabaseHas('audit_logs', ['description' => '@SUM(1,2)']);
        $this->assertDatabaseHas('audit_logs', [
            'model_id' => 10,
            'metadata' => json_encode(['file_name' => '-2+3.pdf']),
        ]);
    }

    public function test_report_csv_export_sanitizes_audit_user_activity_names(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $suspiciousUser = User::factory()->create([
            'role' => 'uploader',
            'name' => '=HYPERLINK("http://evil.example","klik")',
        ]);

        AuditLog::create([
            'user_id' => $suspiciousUser->id,
            'action' => AuditAction::LOGIN->value,
            'description' => 'Login',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test Agent',
        ]);

        $response = $this->actingAs($manager)
            ->postJson('/api/reports/generate', [
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->addDay()->toDateString(),
                'format' => 'csv',
                'type' => 'monthly',
                'content' => ['user_activity'],
            ]);

        $response->assertStatus(200);

        $content = $response->streamedContent();
        $this->assertNotFalse($content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString('Aktivitas Pengguna', $content);

        $this->assertDatabaseHas('users', [
            'id' => $suspiciousUser->id,
            'name' => '=HYPERLINK("http://evil.example","klik")',
        ]);
    }
}
