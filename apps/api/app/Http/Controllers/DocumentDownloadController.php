<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\ModelType;
use App\Http\Requests\BulkActionRequest;
use App\Models\AuditLog;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class DocumentDownloadController extends Controller
{
    private const DISK = 'r2';

    private const MAX_BULK_DOWNLOAD_MB = 200;

    private const MAX_BULK_DOWNLOAD_BYTES = self::MAX_BULK_DOWNLOAD_MB * 1024 * 1024;

    /**
     * Download the specified document.
     */
    #[OA\Get(
        path: '/api/documents/{id}/download',
        operationId: 'downloadDocument',
        summary: 'Download Document (UC-10)',
        description: "Download file dokumen.\n\n**Aturan akses download:**\n- Dokumen **terverifikasi**: semua role bisa download\n- Dokumen **belum terverifikasi**:\n  - Manager: bisa download semua dokumen\n  - Uploader: hanya dokumen miliknya sendiri\n  - QC: hanya dokumen pending (untuk verifikasi)\n  - SBAP: tidak bisa download",
        security: [['cookieAuth' => []]],
        tags: ['Documents'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Document ID', schema: new OA\Schema(type: 'integer', example: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'File PDF', content: new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'This action is unauthorized.')])),
            new OA\Response(response: 404, description: 'Not Found', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Not Found.')])),
        ]
    )]
    public function download(Document $document)
    {
        $this->authorize('download', $document);

        if (! Storage::disk(self::DISK)->exists($document->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        AuditLog::log(
            action: AuditAction::DOWNLOAD_DOCUMENT->value,
            description: "Dokumen '{$document->file_name}' diunduh.",
            metadata: [
                'document_id' => $document->id,
                'document_type' => $document->document_type->value,
                'file_name' => $document->file_name,
                'prodi' => $document->prodi->value,
            ],
            modelType: ModelType::DOCUMENT->value,
            modelId: $document->id
        );

        return $this->streamDocument($document, HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    /**
     * Download multiple documents as ZIP
     */
    #[OA\Post(
        path: '/api/documents/download-multiple',
        operationId: 'downloadMultipleDocuments',
        summary: 'Download Multiple Documents (ZIP)',
        description: "Download beberapa dokumen sekaligus dalam format ZIP.\n\nAkses download sesuai dengan policy:\n- Manager: semua dokumen\n- Uploader: dokumen milik sendiri\n- QC: dokumen pending (untuk verifikasi)\n- SBAP: dokumen terverifikasi saja",
        security: [['cookieAuth' => []]],
        tags: ['Documents'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/DeleteMultipleRequest')),
        responses: [
            new OA\Response(response: 200, description: 'File ZIP berisi dokumen', content: new OA\MediaType(mediaType: 'application/zip', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'This action is unauthorized.')])),
            new OA\Response(response: 422, description: 'Validation Error', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ]
    )]
    public function downloadMultiple(BulkActionRequest $request)
    {
        $request->validate([
            'ids.*' => 'exists:documents,id',
        ]);

        $documentIds = $request->input('ids');
        $documents = Document::whereIn('id', $documentIds)->get();

        foreach ($documents as $document) {
            $this->authorize('download', $document);
        }

        if ((int) $documents->sum('file_size') > self::MAX_BULK_DOWNLOAD_BYTES) {
            throw ValidationException::withMessages([
                'ids' => ['Total ukuran dokumen melebihi batas '.self::MAX_BULK_DOWNLOAD_MB.' MB.'],
            ]);
        }

        $zipFileName = 'documents_'.now()->format('YmdHis').'_'.Str::lower(Str::random(8)).'.zip';
        $tempDir = storage_path('app/temp');

        if (! is_dir($tempDir) && ! mkdir($tempDir, 0700, true) && ! is_dir($tempDir)) {
            throw new RuntimeException('Direktori sementara untuk ZIP tidak dapat dibuat.');
        }

        $zipPath = $tempDir.DIRECTORY_SEPARATOR.$zipFileName;
        $sourceFiles = [];
        $zip = new ZipArchive;

        try {
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat file ZIP.');
            }

            $totalBytes = 0;
            foreach ($documents as $document) {
                $disk = Storage::disk(self::DISK);
                if (! $disk->exists($document->file_path)) {
                    continue;
                }

                $stream = $disk->readStream($document->file_path);
                if (! is_resource($stream)) {
                    throw new RuntimeException("Gagal membaca file dokumen '{$document->file_name}'.");
                }

                $sourcePath = tempnam(sys_get_temp_dir(), 'arsip-zip-');
                if ($sourcePath === false) {
                    fclose($stream);
                    throw new RuntimeException('Gagal membuat file sementara.');
                }

                $out = fopen($sourcePath, 'wb');
                if ($out === false) {
                    fclose($stream);
                    @unlink($sourcePath);
                    throw new RuntimeException('Gagal membuka file sementara.');
                }

                try {
                    $copied = stream_copy_to_stream($stream, $out);
                } finally {
                    fclose($stream);
                    fclose($out);
                }

                if ($copied === false) {
                    @unlink($sourcePath);
                    throw new RuntimeException('Gagal menyalin file dokumen ke ZIP.');
                }

                $totalBytes += $copied;
                if ($totalBytes > self::MAX_BULK_DOWNLOAD_BYTES) {
                    @unlink($sourcePath);
                    throw ValidationException::withMessages([
                        'ids' => ['Total ukuran dokumen melebihi batas '.self::MAX_BULK_DOWNLOAD_MB.' MB.'],
                    ]);
                }

                $sourceFiles[] = $sourcePath;
                $entryName = $this->uniqueZipEntryName($zip, $document->file_name);

                if (! $zip->addFile($sourcePath, $entryName)) {
                    throw new RuntimeException("Gagal menambahkan file '{$entryName}' ke ZIP.");
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan file ZIP.');
            }
            $zip = null;
        } catch (Throwable $e) {
            if ($zip instanceof ZipArchive) {
                @$zip->close();
            }

            foreach ($sourceFiles as $sourcePath) {
                @unlink($sourcePath);
            }

            @unlink($zipPath);

            throw $e;
        }

        foreach ($sourceFiles as $sourcePath) {
            @unlink($sourcePath);
        }

        AuditLog::log(
            action: AuditAction::DOWNLOAD_DOCUMENT->value,
            description: 'Mengunduh '.count($documents).' dokumen sebagai ZIP.',
            metadata: [
                'document_ids' => $documentIds,
                'total_files' => count($documents),
            ]
        );

        return response()->streamDownload(function () use ($zipPath) {
            $stream = @fopen($zipPath, 'rb');

            if ($stream === false) {
                return;
            }

            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                @unlink($zipPath);
            }
        }, $zipFileName, ['Content-Type' => 'application/zip']);
    }

    /**
     * Riwayat unduhan dokumen (diambil dari audit log aksi download_document).
     * SBAP hanya melihat unduhan miliknya sendiri, Manager melihat semua.
     */
    #[OA\Get(
        path: '/api/documents/download-history',
        operationId: 'getDocumentDownloadHistory',
        summary: 'Download History (UC-10)',
        description: "Riwayat unduhan dokumen dari audit log (Manager & SBAP). SBAP hanya menerima riwayat unduhannya sendiri.",
        security: [['cookieAuth' => []]],
        tags: ['Documents'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', description: 'Cari nama file, NPM, prodi, atau deskripsi', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'start_date', in: 'query', description: 'Filter dari tanggal (YYYY-MM-DD)', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', description: 'Filter sampai tanggal (YYYY-MM-DD)', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'per_page', in: 'query', description: 'Jumlah data per halaman', schema: new OA\Schema(type: 'integer', default: 20)),
            new OA\Parameter(name: 'page', in: 'query', description: 'Nomor halaman', schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat unduhan berhasil diambil'),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'This action is unauthorized.')])),
        ]
    )]
    public function history(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasRole('sbap') && ! $user->hasRole('manager')) {
            abort(403, 'This action is unauthorized.');
        }

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $perPage = min((int) ($validated['per_page'] ?? 20), 100);
        $documentType = ModelType::DOCUMENT->value;

        $query = AuditLog::query()
            ->leftJoin('documents', function ($join) use ($documentType) {
                $join->on('documents.id', '=', 'audit_logs.model_id')
                    ->where('audit_logs.model_type', '=', $documentType);
            })
            ->where('audit_logs.action', AuditAction::DOWNLOAD_DOCUMENT->value)
            ->select([
                'audit_logs.*',
                'documents.file_name as document_file_name',
                'documents.npm as document_npm',
                'documents.prodi as document_prodi',
            ])
            ->with('user');

        if ($user->hasRole('sbap')) {
            $query->where('audit_logs.user_id', $user->id);
        }

        if (! empty($validated['start_date'])) {
            $query->whereDate('audit_logs.created_at', '>=', $validated['start_date']);
        }

        if (! empty($validated['end_date'])) {
            $query->whereDate('audit_logs.created_at', '<=', $validated['end_date']);
        }

        if (! empty($validated['search'])) {
            $search = addcslashes((string) $validated['search'], '%_\\');
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('documents.file_name', 'like', "%{$search}%")
                    ->orWhere('documents.npm', 'like', "%{$search}%")
                    ->orWhere('documents.prodi', 'like', "%{$search}%")
                    ->orWhere('audit_logs.description', 'like', "%{$search}%");
            });
        }

        $logs = $query->orderByDesc('audit_logs.created_at')->paginate($perPage);

        $logs->through(function ($log) use ($documentType) {
            return [
                'id' => $log->id,
                'document_id' => $log->model_type === $documentType ? $log->model_id : null,
                'file_name' => $log->document_file_name ?? ($log->metadata['file_name'] ?? null),
                'npm' => $log->document_npm,
                'prodi' => $log->document_prodi,
                'user_name' => $log->user?->name ?? 'System',
                'description' => $log->description,
                'total_files' => $log->metadata['total_files'] ?? null,
                'downloaded_at' => $log->created_at?->toISOString(),
            ];
        });

        return response()->json([
            'message' => 'Riwayat unduhan berhasil diambil.',
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ], 200);
    }

    /**
     * View the specified document inline (PDF Viewer).
     */
    #[OA\Get(
        path: '/api/documents/{id}/view',
        operationId: 'viewDocument',
        summary: 'View Document Inline (PDF Viewer)',
        description: "Menampilkan file dokumen secara inline (untuk PDF viewer di browser).\n\n**Aturan akses view:** sama dengan aturan download.\n- Dokumen **terverifikasi**: semua role bisa view\n- Dokumen **belum terverifikasi**:\n  - Manager: bisa view semua dokumen\n  - Uploader: hanya dokumen miliknya sendiri\n  - QC: hanya dokumen pending (untuk verifikasi)\n  - SBAP: tidak bisa view",
        security: [['cookieAuth' => []]],
        tags: ['Documents'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Document ID', schema: new OA\Schema(type: 'integer', example: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'File PDF inline', content: new OA\MediaType(mediaType: 'application/pdf', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')])),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'This action is unauthorized.')])),
            new OA\Response(response: 404, description: 'Not Found', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Not Found.')])),
        ]
    )]
    public function view(Document $document)
    {
        // Inline view streams the same file as download, so it must follow
        // the same authorization rules as download.
        $this->authorize('download', $document);

        if (! Storage::disk(self::DISK)->exists($document->file_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        AuditLog::log(
            action: AuditAction::VIEW_DOCUMENT->value,
            description: "Dokumen '{$document->file_name}' dilihat.",
            metadata: [
                'document_id' => $document->id,
                'document_type' => $document->document_type->value,
                'file_name' => $document->file_name,
                'prodi' => $document->prodi->value,
            ],
            modelType: ModelType::DOCUMENT->value,
            modelId: $document->id
        );

        return $this->streamDocument($document, HeaderUtils::DISPOSITION_INLINE);
    }

    /**
     * Stream dokumen dengan MIME terdeteksi, nama file aman, dan nosniff.
     */
    private function streamDocument(Document $document, string $disposition): StreamedResponse
    {
        $mime = $this->detectMimeType($document);
        $inlineAllowed = ['application/pdf', 'image/jpeg', 'image/png'];

        if ($disposition === HeaderUtils::DISPOSITION_INLINE && ! in_array($mime, $inlineAllowed, true)) {
            $disposition = HeaderUtils::DISPOSITION_ATTACHMENT;
        }

        $filename = $this->safeFileName($document);
        $fallback = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?? 'dokumen';
        $fallback = str_replace(['%', '"', "'", '\\', '/'], '_', $fallback);

        if ($fallback === '') {
            $fallback = 'dokumen';
        }

        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $filename, $fallback),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        return new StreamedResponse(function () use ($document) {
            $stream = Storage::disk(self::DISK)->readStream($document->file_path);

            if (! is_resource($stream)) {
                return;
            }

            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, $headers);
    }

    /**
     * Deteksi MIME hanya dari magic bytes isi file tersimpan. Ekstensi nama
     * file tidak dipakai sebagai fallback; magic bytes tidak dikenali selalu
     * menghasilkan application/octet-stream.
     */
    private function detectMimeType(Document $document): string
    {
        try {
            $stream = Storage::disk(self::DISK)->readStream($document->file_path);

            if (is_resource($stream)) {
                $head = fread($stream, 16);
                fclose($stream);

                if (is_string($head)) {
                    if (str_starts_with($head, '%PDF-')) {
                        return 'application/pdf';
                    }
                    if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
                        return 'image/png';
                    }
                    if (str_starts_with($head, "\xFF\xD8\xFF")) {
                        return 'image/jpeg';
                    }
                }
            }
        } catch (Throwable) {
            return 'application/octet-stream';
        }

        return 'application/octet-stream';
    }

    /**
     * Nama file aman untuk header tanpa path, control character, atau quote.
     */
    private function safeFileName(Document $document): string
    {
        $name = str_replace('\\', '/', (string) $document->file_name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F"\/\\\\]/', '_', $name) ?? '';
        $name = trim($name, " .");

        return $name !== '' ? $name : 'dokumen-'.$document->id.'.bin';
    }

    private function uniqueZipEntryName(ZipArchive $zip, string $fileName): string
    {
        $fileName = str_replace('\\', '/', $fileName);
        $fileName = basename($fileName);
        $fileName = preg_replace('/[\x00-\x1F\x7F]/', '_', $fileName) ?? 'dokumen';

        if ($fileName === '' || $fileName === '.' || $fileName === '..') {
            $fileName = 'dokumen';
        }

        $pathInfo = pathinfo($fileName);
        $base = $pathInfo['filename'] ?? 'dokumen';
        $extension = isset($pathInfo['extension']) && $pathInfo['extension'] !== ''
            ? '.'.$pathInfo['extension']
            : '';

        $candidate = $base.$extension;
        $counter = 1;

        while ($zip->locateName($candidate) !== false) {
            $candidate = $base.'_'.$counter.$extension;
            $counter++;
        }

        return $candidate;
    }
}
