<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\CheckEmailRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\SsoLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\CampusSsoService;
use App\Services\LoginAttemptService;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    /**
     * Get CSRF Cookie.
     */
    #[OA\Get(
        path: '/sanctum/csrf-cookie',
        operationId: 'getCsrfCookie',
        summary: 'Get CSRF Cookie',
        description: 'Mengambil CSRF cookie yang diperlukan untuk autentikasi. Cookie `XSRF-TOKEN` akan otomatis tersimpan.',
        tags: ['Authentication'],
        responses: [
            new OA\Response(response: 204, description: 'No Content - CSRF cookie berhasil disimpan'),
        ]
    )]
    public function csrfCookie(): void
    {
        // This method is handled by Sanctum directly.
        // The annotation is placed here for documentation purposes only.
    }

    /**
     * Return the session CSRF token as JSON so a cross-origin dashboard can
     * send it through the X-CSRF-TOKEN header without reading the backend
     * domain's XSRF-TOKEN cookie.
     */
    #[OA\Get(
        path: '/api/auth/csrf-token',
        operationId: 'getCsrfToken',
        summary: 'Get CSRF Token (JSON)',
        description: "Mengembalikan CSRF token sesi aktif dalam bentuk JSON (Public, throttle 30 request/menit).\n\nGunakan nilai `csrf_token` pada header `X-CSRF-TOKEN` untuk request tulis dari dashboard cross-origin yang tidak dapat membaca cookie `XSRF-TOKEN` domain backend. Panggil setelah `GET /sanctum/csrf-cookie` atau selama sesi aktif. Respons `400` bila request tidak memiliki sesi (mis. origin tidak terdaftar di `SANCTUM_STATEFUL_DOMAINS`).",
        tags: ['Authentication'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'CSRF token sesi',
                content: new OA\JsonContent(
                    required: ['csrf_token'],
                    properties: [
                        new OA\Property(property: 'csrf_token', type: 'string', example: 'Jb2kcsrftokenexample'),
                    ]
                )
            ),
            new OA\Response(
                response: 400,
                description: 'Sesi tidak tersedia untuk origin ini',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Sesi tidak tersedia untuk origin ini.'),
                    ]
                )
            ),
            new OA\Response(response: 429, description: 'Terlalu banyak request (throttle 30 request/menit)'),
        ]
    )]
    public function csrfToken(Request $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'Sesi tidak tersedia untuk origin ini.',
            ], 400);
        }

        return response()->json([
            'csrf_token' => csrf_token(),
        ]);
    }

    /**
     * Check if email is available.
     *
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/api/auth/check-email',
        operationId: 'checkEmail',
        summary: 'Check Email Availability (UC-12)',
        description: 'Cek apakah email sudah terdaftar (Public).',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'new.user@example.com'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Email tersedia',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'available', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Email tersedia.'),
                    ]
                )
            ),
            new OA\Response(
                response: 422,
                description: 'Email sudah terdaftar atau tidak valid',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')
            ),
        ]
    )]
    public function checkEmail(CheckEmailRequest $request): JsonResponse
    {
        $exists = \App\Models\User::where('email', $request->email)->exists();

        return response()->json([
            'available' => !$exists,
            'message' => $exists ? 'Email sudah digunakan.' : 'Email tersedia.',
        ]);
    }

    /**
     * Handle login request for Sanctum Stateful (Session-Based) API.
     * Authentication is managed via HTTP-only session cookies.
     * No tokens are issued — the session cookie IS the credential.
     *
     * @param LoginRequest $request
     * @return JsonResponse
     * @throws ValidationException
     */
    #[OA\Post(
        path: '/api/auth/login',
        operationId: 'login',
        summary: 'Login',
        description: 'Login dengan email dan password. Autentikasi menggunakan session cookie (bukan token).',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/LoginRequest')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login berhasil',
                content: new OA\JsonContent(ref: '#/components/schemas/LoginResponse')
            ),
            new OA\Response(
                response: 422,
                description: 'Validation error - Kredensial salah atau field tidak valid',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Email atau password salah.'),
                        new OA\Property(
                            property: 'errors',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'email', type: 'array', items: new OA\Items(type: 'string'), example: ['Email atau password salah.']),
                            ]
                        ),
                        new OA\Property(property: 'remaining_attempts', type: 'integer', description: 'Sisa percobaan login sebelum akun dikunci', example: 4),
                    ]
                )
            ),
        ]
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        if (!Auth::attempt($credentials)) {
            // Record failed attempt
            $loginAttemptService = app(LoginAttemptService::class);
            $loginAttemptService->recordFailedAttempt($request->email, $request);

            $remaining = $loginAttemptService->getRemainingAttempts($request->email);

            // Log failed login attempt for security monitoring
            AuditLog::log(
                action: AuditAction::LOGIN->value,
                description: "Login gagal untuk email: {$request->email}.",
                metadata: [
                    'email' => $request->email,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'remaining_attempts' => $remaining,
                ]
            );

            return response()->json([
                'message' => 'Email atau password salah.',
                'errors' => [
                    'email' => [
                        'Email atau password salah.'
                    ],
                ],
                'remaining_attempts' => $remaining,
            ], 422);
        }

        // Clear attempts on successful login
        app(LoginAttemptService::class)->clearAttempts($request->email);

        // Regenerate session to prevent session fixation attacks
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user = Auth::user();

        // Log successful login
        AuditLog::log(
            action: AuditAction::LOGIN->value,
            description: "User {$user->name} berhasil login.",
            metadata: [
                'user_id' => $user->id,
                'email' => $user->email,
                'role' => $user->role->value,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]
        );

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => [
                'user' => new UserResource($user),
            ],
        ], 200);
    }

    /**
     * Login dengan akun SSO kampus.
     *
     * Backend memanggil endpoint SSO kampus dengan header X-API-Key,
     * lalu mencocokkan akun kampus dengan user lokal berdasarkan email/nip.
     */
    #[OA\Post(
        path: '/api/auth/sso-login',
        operationId: 'ssoLogin',
        summary: 'Login SSO Kampus',
        description: "Login menggunakan akun SSO kampus. Backend meneruskan `username` dan `password` ke endpoint SSO kampus dengan header `X-API-Key` (nilai tidak pernah diekspos ke klien). Jika SSO sukses, user lokal dicari berdasarkan email (atau NIP). Jika `CAMPUS_SSO_AUTO_CREATE=false`, akun kampus harus sudah terdaftar di aplikasi. Throttle 10 request/menit dan lockout setelah 5 percobaan gagal.",
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/SsoLoginRequest')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login SSO berhasil',
                content: new OA\JsonContent(ref: '#/components/schemas/LoginResponse')
            ),
            new OA\Response(
                response: 403,
                description: 'Akun SSO valid tetapi belum terdaftar di aplikasi',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Akun SSO Anda belum terdaftar di sistem. Hubungi Manager untuk mendaftarkan akun.'),
                    ]
                )
            ),
            new OA\Response(
                response: 422,
                description: 'Kredensial SSO salah atau field tidak valid',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Username atau password SSO salah.'),
                        new OA\Property(
                            property: 'errors',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'username', type: 'array', items: new OA\Items(type: 'string'), example: ['Username atau password SSO salah.']),
                            ]
                        ),
                        new OA\Property(property: 'remaining_attempts', type: 'integer', description: 'Sisa percobaan login sebelum akun dikunci', example: 4),
                    ]
                )
            ),
            new OA\Response(response: 429, description: 'Terlalu banyak percobaan login (lockout sementara)'),
            new OA\Response(
                response: 502,
                description: 'Respons SSO kampus tidak valid / tidak berisi data akun',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
            ),
            new OA\Response(
                response: 503,
                description: 'SSO kampus belum dikonfigurasi atau tidak dapat dihubungi',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
            ),
        ]
    )]
    public function ssoLogin(SsoLoginRequest $request): JsonResponse
    {
        $username = (string) $request->input('username');
        $loginAttemptService = app(LoginAttemptService::class);

        $result = app(CampusSsoService::class)->authenticate(
            $username,
            (string) $request->input('password')
        );

        if (! $result['success']) {
            $code = $result['code'] ?? 'upstream';

            if ($code === 'invalid_credentials') {
                $loginAttemptService->recordFailedAttempt($username, $request);
                $remaining = $loginAttemptService->getRemainingAttempts($username);

                AuditLog::log(
                    action: AuditAction::LOGIN->value,
                    description: "Login SSO gagal untuk akun: {$username}.",
                    metadata: [
                        'username' => $username,
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'remaining_attempts' => $remaining,
                        'method' => 'sso',
                    ]
                );

                return response()->json([
                    'message' => 'Username atau password SSO salah.',
                    'errors' => [
                        'username' => [
                            'Username atau password SSO salah.',
                        ],
                    ],
                    'remaining_attempts' => $remaining,
                ], 422);
            }

            $status = match ($code) {
                'missing_identity' => 502,
                default => 503,
            };

            return response()->json([
                'message' => $result['message'] ?? 'Login SSO kampus gagal. Coba lagi beberapa saat.',
            ], $status);
        }

        $ssoUser = $result['user'];

        $user = User::whereRaw('LOWER(email) = ?', [$ssoUser['email']])->first();

        if (! $user && ! empty($ssoUser['nip'])) {
            $user = User::where('nip', $ssoUser['nip'])->first();
        }

        if (! $user) {
            if (! config('services.campus_sso.auto_create', false)) {
                AuditLog::log(
                    action: AuditAction::LOGIN->value,
                    description: "Login SSO ditolak: akun {$ssoUser['email']} belum terdaftar.",
                    metadata: [
                        'email' => $ssoUser['email'],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'method' => 'sso',
                    ]
                );

                return response()->json([
                    'message' => 'Akun SSO Anda belum terdaftar di sistem. Hubungi Manager untuk mendaftarkan akun.',
                ], 403);
            }

            $role = UserRole::tryFrom((string) config('services.campus_sso.default_role', 'uploader'))
                ?? UserRole::UPLOADER;

            $user = User::create([
                'name' => $ssoUser['name'] ?? $ssoUser['email'],
                'email' => $ssoUser['email'],
                'nip' => $ssoUser['nip'] ?? null,
                'password' => Str::random(64),
                'role' => $role,
            ]);
        }

        $loginAttemptService->clearAttempts($username);

        Auth::login($user);

        // Regenerate session to prevent session fixation attacks
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        AuditLog::log(
            action: AuditAction::LOGIN->value,
            description: "User {$user->name} berhasil login via SSO kampus.",
            metadata: [
                'user_id' => $user->id,
                'email' => $user->email,
                'role' => $user->role->value,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'method' => 'sso',
            ],
            userId: $user->id
        );

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => [
                'user' => new UserResource($user),
            ],
        ], 200);
    }

    /**
     * Handle logout request.
     * Invalidates the current session and regenerates the CSRF token.
     *
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/api/auth/logout',
        operationId: 'logout',
        summary: 'Logout',
        description: 'Logout dan invalidate session',
        security: [['cookieAuth' => []]],
        tags: ['Authentication'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Logout berhasil',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Logout berhasil.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')])),
        ]
    )]
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        // Log logout before invalidating session
        AuditLog::log(
            action: AuditAction::LOGOUT->value,
            description: "User {$user->name} logout.",
            metadata: [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip_address' => $request->ip(),
            ],
            userId: $user->id
        );

        // Logout: clear auth state
        Auth::guard('web')->logout();

        // Invalidate session and regenerate CSRF token if session exists
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Logout berhasil.',
        ], 200);
    }

    /**
     * Change the password of the authenticated user.
     */
    #[OA\Post(
        path: '/api/auth/change-password',
        operationId: 'changePassword',
        summary: 'Ubah Password',
        description: 'Mengubah password user yang sedang login. Password lama harus benar.',
        security: [['cookieAuth' => []]],
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['current_password', 'password', 'password_confirmation'],
                properties: [
                    new OA\Property(property: 'current_password', type: 'string', example: 'password'),
                    new OA\Property(property: 'password', type: 'string', example: 'PasswordBaru123'),
                    new OA\Property(property: 'password_confirmation', type: 'string', example: 'PasswordBaru123'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Password berhasil diubah', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Password berhasil diubah.')])),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validation Error', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ]
    )]
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password lama tidak sesuai.'],
            ]);
        }

        $user->update(['password' => $request->password]);

        AuditLog::log(
            action: AuditAction::CHANGE_PASSWORD->value,
            description: "User {$user->name} mengubah password.",
            metadata: [
                'user_id' => $user->id,
                'email' => $user->email,
            ],
            userId: $user->id
        );

        return response()->json([
            'message' => 'Password berhasil diubah.',
        ], 200);
    }

    /**
     * Get authenticated user.
     *
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Get(
        path: '/api/auth/me',
        operationId: 'getCurrentUser',
        summary: 'Get Current User',
        description: 'Mengambil data user yang sedang login',
        security: [['cookieAuth' => []]],
        tags: ['Authentication'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Data user berhasil diambil',
                content: new OA\JsonContent(ref: '#/components/schemas/UserResponse')
            ),
            new OA\Response(response: 401, description: 'Unauthenticated', content: new OA\JsonContent(properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.')])),
        ]
    )]
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'message' => 'Tidak terautentikasi.',
            ], 401);
        }

        return response()->json([
            'message' => 'Data pengguna berhasil diambil.',
            'data' => new UserResource($user),
        ], 200);
    }
}
