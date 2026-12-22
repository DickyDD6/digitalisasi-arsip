<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SystemSettingValidationTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->create(['role' => 'manager']);

        foreach ([
            ['key' => 'max_upload_size_mb', 'value' => '10', 'group_name' => 'storage'],
            ['key' => 'allowed_file_types', 'value' => 'pdf,jpg,png', 'group_name' => 'storage'],
            ['key' => 'app_name', 'value' => 'Digitalisasi Arsip', 'group_name' => 'general'],
            ['key' => 'notification_email_enabled', 'value' => 'true', 'group_name' => 'notification'],
        ] as $setting) {
            SystemSetting::create($setting);
        }
    }

    public function test_manager_can_update_all_supported_settings_with_valid_values(): void
    {
        $response = $this->actingAs($this->manager)
            ->putJson('/api/system-settings', [
                'settings' => [
                    ['key' => 'max_upload_size_mb', 'value' => '100'],
                    ['key' => 'allowed_file_types', 'value' => 'pdf,jpg,jpeg,png'],
                    ['key' => 'app_name', 'value' => 'Arsip Akademik FT Unpas'],
                    ['key' => 'notification_email_enabled', 'value' => 'false'],
                ],
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'max_upload_size_mb',
            'value' => '100',
            'updated_by' => $this->manager->id,
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'allowed_file_types',
            'value' => 'pdf,jpg,jpeg,png',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'app_name',
            'value' => 'Arsip Akademik FT Unpas',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'notification_email_enabled',
            'value' => 'false',
        ]);
    }

    #[DataProvider('invalidSettingsProvider')]
    public function test_invalid_setting_value_is_rejected(string $key, string $value, string $errorKey): void
    {
        $response = $this->actingAs($this->manager)
            ->putJson('/api/system-settings', [
                'settings' => [
                    ['key' => $key, 'value' => $value],
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([$errorKey]);

        $this->assertDatabaseMissing('system_settings', [
            'key' => $key,
            'value' => $value,
        ]);
    }

    public static function invalidSettingsProvider(): array
    {
        return [
            'upload size bukan angka' => ['max_upload_size_mb', 'abc', 'settings.0.value'],
            'upload size nol' => ['max_upload_size_mb', '0', 'settings.0.value'],
            'upload size negatif' => ['max_upload_size_mb', '-5', 'settings.0.value'],
            'upload size desimal' => ['max_upload_size_mb', '12.5', 'settings.0.value'],
            'upload size melebihi 100' => ['max_upload_size_mb', '101', 'settings.0.value'],
            'tipe file kosong' => ['allowed_file_types', '', 'settings.0.value'],
            'tipe file tidak diizinkan' => ['allowed_file_types', 'exe', 'settings.0.value'],
            'tipe file duplikat' => ['allowed_file_types', 'pdf,pdf', 'settings.0.value'],
            'tipe file token kosong' => ['allowed_file_types', 'pdf,,jpg', 'settings.0.value'],
            'app name kosong' => ['app_name', '', 'settings.0.value'],
            'app name lebih dari 100 karakter' => ['app_name', str_repeat('a', 101), 'settings.0.value'],
            'notification bukan boolean string' => ['notification_email_enabled', 'yes', 'settings.0.value'],
            'key tidak dikenal' => ['unknown_key', 'x', 'settings.0.key'],
        ];
    }

    public function test_duplicate_setting_keys_are_rejected(): void
    {
        $response = $this->actingAs($this->manager)
            ->putJson('/api/system-settings', [
                'settings' => [
                    ['key' => 'app_name', 'value' => 'Satu'],
                    ['key' => 'app_name', 'value' => 'Dua'],
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['settings.1.key']);
    }

    public function test_only_manager_can_update_system_settings(): void
    {
        foreach (['uploader', 'qc', 'sbap'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->putJson('/api/system-settings', [
                    'settings' => [
                        ['key' => 'max_upload_size_mb', 'value' => '50'],
                    ],
                ])
                ->assertStatus(403);
        }

        $this->assertDatabaseHas('system_settings', [
            'key' => 'max_upload_size_mb',
            'value' => '10',
        ]);
    }
}
