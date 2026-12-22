<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Exceptions\BackupInProgressException;
use App\Http\Resources\BackupResource;
use App\Http\Resources\BackupVerificationResource;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\BackupVerification;
use App\Services\BackupService;
use App\Services\BackupVerificationService;
use App\Support\PublicErrorMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BackupController extends Controller
{
    public function __construct(private readonly BackupService $backupService) {}

    /**
     * Riwayat backup beserta konfigurasi backup (Manager only).
     */
    #[OA\Get(
        path: '/api/backups',
        operationId: 'listBackups',
        summary: 'Riwayat Backup',
        description: 'Mengambil riwayat backup database/arsip beserta konfigurasi backup aktif (Manager only).',
        security: [['cookieAuth' => []]],
        tags: ['Backups'],
        parameters: [
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Jumlah data per halaman (default 20, nilai di atas 100 di-cap ke 100)', schema: new OA\Schema(type: 'integer', minimum: 1, default: 20)),
            new OA\Parameter(name: 'page', in: 'query', description: 'Nomor halaman', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat backup berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/BackupListResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden - bukan Manager', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validation Error', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Backup::class);

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $perPage = min((int) ($validated['per_page'] ?? 20), 100);
        $backups = Backup::with('triggeredBy')->latest()->paginate($perPage);

        return response()->json([
            'message' => 'Riwayat backup berhasil diambil.',
            'data' => BackupResource::collection($backups->getCollection()),
            'meta' => [
                'current_page' => $backups->currentPage(),
                'last_page' => $backups->lastPage(),
                'per_page' => $backups->perPage(),
                'total' => $backups->total(),
            ],
            'settings' => $this->settings(),
        ], 200);
    }

    /**
     * Jalankan backup baru (Manager only).
     */
    #[OA\Post(
        path: '/api/backups',
        operationId: 'createBackup',
        summary: 'Jalankan Backup Baru',
        description: "Menjalankan backup database/arsip secara sinkron (Manager only).\n\nRespons `409` bila backup lain sedang berjalan. Pesan error internal disanitasi; detail lengkap hanya ada di log server.",
        security: [['cookieAuth' => []]],
        tags: ['Backups'],
        responses: [
            new OA\Response(response: 201, description: 'Backup berhasil dibuat', content: new OA\JsonContent(ref: '#/components/schemas/BackupResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden - bukan Manager', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(
                response: 409,
                description: 'Backup lain sedang berjalan',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Backup lain sedang berjalan. Tunggu hingga selesai.')])
            ),
            new OA\Response(
                response: 500,
                description: 'Backup gagal (pesan disanitasi)',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Backup gagal dijalankan: terjadi kesalahan internal. Periksa log server.')])
            ),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Backup::class);

        try {
            $backup = $this->backupService->run($request->user()->id);
        } catch (BackupInProgressException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Backup gagal dijalankan: '.PublicErrorMessage::forClient(
                    $e,
                    'terjadi kesalahan internal. Periksa log server.'
                ),
            ], 500);
        }

        AuditLog::log(
            action: AuditAction::CREATE_BACKUP->value,
            description: "Backup '{$backup->filename}' berhasil dibuat.",
            metadata: [
                'backup_id' => $backup->id,
                'filename' => $backup->filename,
                'size_bytes' => $backup->size_bytes,
            ],
            userId: $request->user()->id
        );

        return response()->json([
            'message' => 'Backup berhasil dibuat.',
            'data' => new BackupResource($backup->load('triggeredBy')),
        ], 201);
    }

    /**
     * Verifikasi restore backup sukses terbaru (Manager only).
     *
     * Hasil selalu disimpan; kegagalan verifikasi tetap dikembalikan sebagai
     * data agar dashboard bisa menampilkan penyebabnya.
     */
    #[OA\Post(
        path: '/api/backups/verify',
        operationId: 'verifyBackup',
        summary: 'Verifikasi Restore Backup',
        description: "Menjalankan verifikasi restore untuk backup sukses terbaru atau `backup_id` tertentu (Manager only).\n\nHasil selalu disimpan. Kegagalan verifikasi tetap menghasilkan `200` dengan `data.status = failed` dan pesan penyebab; `422` hanya bila backup tidak ditemukan atau belum ada backup sukses.",
        security: [['cookieAuth' => []]],
        tags: ['Backups'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'backup_id', type: 'integer', nullable: true, description: 'Opsional. Bila tidak diisi, sistem memakai backup sukses terbaru.', example: 12),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Hasil verifikasi backup (sukses atau gagal)', content: new OA\JsonContent(ref: '#/components/schemas/BackupVerificationResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden - bukan Manager', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(
                response: 422,
                description: 'Backup tidak ditemukan atau belum ada backup sukses',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Belum ada backup sukses untuk diverifikasi.')])
            ),
        ]
    )]
    public function verify(Request $request, BackupVerificationService $verifier): JsonResponse
    {
        $this->authorize('create', Backup::class);

        $backupId = $request->input('backup_id');

        $backup = $backupId !== null
            ? Backup::query()->find((int) $backupId)
            : Backup::query()
                ->where('status', Backup::STATUS_COMPLETED)
                ->orderByDesc('finished_at')
                ->first();

        if ($backup === null) {
            return response()->json([
                'message' => $backupId !== null
                    ? "Backup dengan ID {$backupId} tidak ditemukan."
                    : 'Belum ada backup sukses untuk diverifikasi.',
            ], 422);
        }

        $outcome = $verifier->verifyAndRecord($backup, false, $request->user()->id);
        $resource = new BackupVerificationResource(
            $outcome['verification']->load('backup', 'triggeredBy')
        );

                AuditLog::log(
            action: AuditAction::VERIFY_BACKUP->value,
            description: $outcome['passed']
                ? "Backup '{$backup->filename}' berhasil diverifikasi."
                : "Verifikasi backup '{$backup->filename}' gagal: {$outcome['error']}",
            metadata: [
                'backup_id' => $backup->id,
                'filename' => $backup->filename,
                'passed' => $outcome['passed'],
            ],
            userId: $request->user()->id
        );

        if (! $outcome['passed']) {
            return response()->json([
                'message' => 'Verifikasi backup gagal: ' . $outcome['error'],
                'data' => $resource,
            ], 200);
        }

        return response()->json([
            'message' => 'Backup berhasil diverifikasi.',
            'data' => $resource,
        ], 200);
    }

    /**
     * Hasil verifikasi backup terakhir (Manager only).
     */
    #[OA\Get(
        path: '/api/backups/verifications/latest',
        operationId: 'getLatestBackupVerification',
        summary: 'Hasil Verifikasi Backup Terakhir',
        description: 'Mengambil hasil verifikasi restore backup terakhir (Manager only). `data` bernilai `null` bila belum ada verifikasi.',
        security: [['cookieAuth' => []]],
        tags: ['Backups'],
        responses: [
            new OA\Response(response: 200, description: 'Verifikasi backup terakhir berhasil diambil', content: new OA\JsonContent(ref: '#/components/schemas/BackupVerificationResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden - bukan Manager', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function latestVerification(): JsonResponse
    {
        $this->authorize('viewAny', Backup::class);

        $verification = BackupVerification::query()
            ->with(['backup', 'triggeredBy'])
            ->latest()
            ->first();

        return response()->json([
            'message' => $verification !== null
                ? 'Verifikasi backup terakhir berhasil diambil.'
                : 'Belum ada verifikasi backup.',
            'data' => $verification !== null
                ? new BackupVerificationResource($verification)
                : null,
        ], 200);
    }

    /**
     * Unduh file dump database dari penyimpanan backup (Manager only).
     */
    #[OA\Get(
        path: '/api/backups/{backup}/download',
        operationId: 'downloadBackup',
        summary: 'Unduh File Backup',
        description: 'Mengunduh file dump database backup sebagai arsip `.sql.gz` (Manager only). Aksi dicatat di audit log.',
        security: [['cookieAuth' => []]],
        tags: ['Backups'],
        parameters: [
            new OA\Parameter(name: 'backup', in: 'path', required: true, description: 'ID backup', schema: new OA\Schema(type: 'integer', example: 12)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'File backup (.sql.gz)', content: new OA\MediaType(mediaType: 'application/gzip', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden - bukan Manager', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Backup atau file backup tidak ditemukan', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function download(Backup $backup): StreamedResponse
    {
        $this->authorize('view', $backup);

        $disk = Storage::disk($backup->disk);

                if (! $disk->exists($backup->path)) {
            abort(404, 'File backup tidak ditemukan di penyimpanan.');
        }

        AuditLog::log(
            action: AuditAction::DOWNLOAD_BACKUP->value,
            description: "File backup '{$backup->filename}' diunduh.",
            metadata: [
                'backup_id' => $backup->id,
                'filename' => $backup->filename,
            ],
            userId: request()->user()?->id
        );

        return $disk->download($backup->path, $backup->filename . '.sql.gz');
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return [
            'retention_days' => (int) config('backup.retention_days', 14),
            'schedule_at' => (string) config('backup.schedule_at', '02:00'),
            'disk' => $this->backupService->diskName(),
            'disk_configured' => $this->backupService->isConfigured(),
            'fallback_mode' => $this->backupService->isFallbackMode(),
            'backup_bucket' => config(
                'filesystems.disks.'.$this->backupService->diskName().'.bucket'
            ),
            'include_files' => (bool) config('backup.include_files'),
            'include_env' => (bool) config('backup.include_env')
                && filled(config('backup.archive_password')),
        ];
    }
}
