<?php

namespace App\Console\Commands;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\Prodi;
use App\Models\Document;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportR2Documents extends Command
{
    protected $signature = 'documents:import-r2
        {--dry-run : Tampilkan rencana impor tanpa menulis ke database}';

    protected $description = 'Buat record documents untuk file lama di R2 yang belum punya baris di database (hanya membaca R2)';

    public function handle(): int
    {
        $diskName = (string) config('r2_import.disk', 'r2');
        $defaults = (array) config('r2_import.defaults', []);
        $files = (array) config('r2_import.files', []);
        $dryRun = (bool) $this->option('dry-run');

        if ($files === []) {
            $this->error('Daftar file kosong. Isi config/r2_import.php bagian "files".');

            return self::FAILURE;
        }

        $disk = Storage::disk($diskName);
        $defaultUserId = (int) ($defaults['uploaded_by'] ?? 0);

        if ($defaultUserId < 1 || ! User::whereKey($defaultUserId)->exists()) {
            $this->error("User default (uploaded_by={$defaultUserId}) tidak ditemukan. Ubah config/r2_import.php.");

            return self::FAILURE;
        }

        $created = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($files as $path => $overrides) {
            $path = ltrim((string) $path, '/');
            $overrides = is_array($overrides) ? $overrides : [];

            $existing = Document::withTrashed()->where('file_path', $path)->first();
            if ($existing !== null) {
                $this->line("[LEWATI] {$path} — sudah ada di database (id {$existing->id})");
                $skipped++;

                continue;
            }

            if (! $disk->exists($path)) {
                $this->error("[GAGAL] {$path} — file tidak ditemukan di disk {$diskName}");
                $failed++;

                continue;
            }

            $meta = array_replace($defaults, $overrides);
            $typeValue = (string) ($meta['document_type'] ?? $this->typeFromPath($path));

            $documentType = DocumentType::tryFrom($typeValue);
            $prodi = Prodi::tryFrom((string) ($meta['prodi'] ?? ''));
            $status = DocumentStatus::tryFrom((string) ($meta['status'] ?? ''));
            $uploadedBy = (int) ($meta['uploaded_by'] ?? 0);

            $validationError = match (true) {
                $documentType === null => "document_type tidak valid: {$typeValue}",
                $prodi === null => 'prodi tidak valid: '.(string) ($meta['prodi'] ?? ''),
                $status === null => 'status tidak valid: '.(string) ($meta['status'] ?? ''),
                $uploadedBy < 1 || ! User::whereKey($uploadedBy)->exists() => "uploaded_by tidak ditemukan: {$uploadedBy}",
                default => $this->validateRequiredMetadata($documentType, $meta),
            };

            if ($validationError !== null) {
                $this->error("[GAGAL] {$path} — {$validationError}");
                $failed++;

                continue;
            }

            $data = $this->buildMetadata($documentType, $meta);
            $duplicateKey = Document::generateDuplicateKey($data);

            $duplicate = Document::withTrashed()->where('duplicate_key', $duplicateKey)->first();
            if ($duplicate !== null) {
                $this->error("[GAGAL] {$path} — duplicate_key bentrok dengan dokumen id {$duplicate->id}. Ubah metadata di config/r2_import.php.");
                $failed++;

                continue;
            }

            $payload = [
                'document_type' => $documentType->value,
                'duplicate_key' => $duplicateKey,
                'file_path' => $path,
                'file_name' => (string) ($meta['file_name'] ?? basename($path)),
                'file_size' => (int) $disk->size($path),
                'prodi' => $prodi->value,
                'tahun_ajaran' => $data['tahun_ajaran'],
                'mata_kuliah' => $data['mata_kuliah'],
                'kelas' => $data['kelas'],
                'tahun_lulus' => $data['tahun_lulus'],
                'npm' => $data['npm'],
                'status' => $status->value,
                'uploaded_by' => $uploadedBy,
                'verified_by' => null,
                'verified_at' => null,
                'verification_note' => null,
            ];

            if ($status !== DocumentStatus::PENDING) {
                $payload['verified_by'] = $uploadedBy;
                $payload['verified_at'] = now();
                $payload['verification_note'] = $status === DocumentStatus::REJECTED
                    ? (string) ($meta['verification_note'] ?? 'Dokumen lama diimpor dari R2.')
                    : null;
            }

            if ($dryRun) {
                $this->line("[DRY-RUN] {$path} → {$documentType->value} | {$prodi->value} | status {$status->value}");
                $created++;

                continue;
            }

            $document = DB::transaction(fn () => Document::create($payload));
            $this->line("[DIBUAT] {$path} → id {$document->id}");
            $created++;
        }

        $this->newLine();
        $this->line(($dryRun ? '[DRY-RUN] ' : '')."Selesai: dibuat={$created}, dilewati={$skipped}, gagal={$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function typeFromPath(string $path): string
    {
        $segments = explode('/', $path);

        return (string) ($segments[1] ?? '');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function validateRequiredMetadata(DocumentType $documentType, array $meta): ?string
    {
        $required = $documentType === DocumentType::NILAI
            ? ['tahun_ajaran', 'mata_kuliah', 'kelas']
            : ['tahun_lulus', 'npm'];

        foreach ($required as $key) {
            if (! isset($meta[$key]) || trim((string) $meta[$key]) === '') {
                return "metadata '{$key}' wajib diisi untuk tipe {$documentType->value}";
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{document_type: string, prodi: string, tahun_ajaran: ?string, mata_kuliah: ?string, kelas: ?string, tahun_lulus: ?string, npm: ?string}
     */
    private function buildMetadata(DocumentType $documentType, array $meta): array
    {
        $isNilai = $documentType === DocumentType::NILAI;

        return [
            'document_type' => $documentType->value,
            'prodi' => (string) $meta['prodi'],
            'tahun_ajaran' => $isNilai ? (string) $meta['tahun_ajaran'] : null,
            'mata_kuliah' => $isNilai ? (string) $meta['mata_kuliah'] : null,
            'kelas' => $isNilai ? (string) $meta['kelas'] : null,
            'tahun_lulus' => $isNilai ? null : (string) $meta['tahun_lulus'],
            'npm' => $isNilai ? null : (string) $meta['npm'],
        ];
    }
}
