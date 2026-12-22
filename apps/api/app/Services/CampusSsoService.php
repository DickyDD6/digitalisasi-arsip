<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien untuk API SSO kampus.
 *
 * Mengirim username dan password ke endpoint SSO kampus dengan header
 * X-API-Key, lalu menormalkan data user yang dikembalikan. Password dan
 * API key tidak pernah ditulis ke log.
 */
class CampusSsoService
{
    /**
     * Autentikasi kredensial user ke SSO kampus.
     *
     * @return array{success: bool, code?: string, message?: string, user?: array{email: string, name: ?string, nip: ?string}}
     */
    public function authenticate(string $username, string $password): array
    {
        $url = (string) config('services.campus_sso.url');
        $apiKey = (string) config('services.campus_sso.api_key');

        if ($url === '' || $apiKey === '') {
            Log::error('Campus SSO belum dikonfigurasi (CAMPUS_SSO_URL / CAMPUS_SSO_API_KEY kosong).');

            return [
                'success' => false,
                'code' => 'not_configured',
                'message' => 'Login SSO kampus belum dikonfigurasi. Hubungi administrator.',
            ];
        }

        $usernameField = (string) config('services.campus_sso.username_field', 'username');
        $passwordField = (string) config('services.campus_sso.password_field', 'password');

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout((int) config('services.campus_sso.timeout', 10))
                ->withHeaders(['X-API-Key' => $apiKey])
                ->post($url, [
                    $usernameField => $username,
                    $passwordField => $password,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Campus SSO tidak dapat dihubungi.', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'code' => 'unreachable',
                'message' => 'Layanan SSO kampus tidak dapat dihubungi. Coba lagi beberapa saat.',
            ];
        }

        $upstreamMessage = (string) ($response->json('message') ?? '');

        if ($response->status() === 401 && stripos($upstreamMessage, 'api key') !== false) {
            Log::error('Campus SSO menolak API key aplikasi.', [
                'status' => $response->status(),
                'upstream_message' => $upstreamMessage,
            ]);

            return [
                'success' => false,
                'code' => 'invalid_api_key',
                'message' => 'API key SSO kampus ditolak. Hubungi administrator untuk memeriksa konfigurasi.',
            ];
        }

        if (in_array($response->status(), [401, 403, 422], true)) {
            Log::info('Campus SSO menolak kredensial.', [
                'status' => $response->status(),
                'username' => $username,
            ]);

            return [
                'success' => false,
                'code' => 'invalid_credentials',
                'message' => 'Username atau password SSO salah.',
            ];
        }

        if (! $response->successful()) {
            Log::warning('Campus SSO mengembalikan status error.', [
                'status' => $response->status(),
            ]);

            return [
                'success' => false,
                'code' => 'upstream',
                'message' => 'Layanan SSO kampus sedang bermasalah. Coba lagi beberapa saat.',
            ];
        }

        $body = $response->json();

        if (! is_array($body)) {
            Log::warning('Respons Campus SSO bukan JSON yang valid.');

            return [
                'success' => false,
                'code' => 'upstream',
                'message' => 'Layanan SSO kampus mengembalikan respons yang tidak valid.',
            ];
        }

        if (array_key_exists('success', $body) && ! $body['success']) {
            return [
                'success' => false,
                'code' => 'invalid_credentials',
                'message' => 'Username atau password SSO salah.',
            ];
        }

        $user = $this->extractUser($body);

        if (! $user) {
            Log::warning('Campus SSO sukses tetapi data user tidak dikenali.', [
                'keys' => array_keys($body),
            ]);

            return [
                'success' => false,
                'code' => 'missing_identity',
                'message' => 'Respons SSO kampus tidak berisi data akun yang dikenali. Hubungi administrator.',
            ];
        }

        return [
            'success' => true,
            'user' => $user,
        ];
    }

    /**
     * Cari data user pada beberapa kemungkinan bentuk respons SSO.
     *
     * @param  array<string, mixed>  $body
     * @return array{email: string, name: ?string, nip: ?string}|null
     */
    private function extractUser(array $body): ?array
    {
        $candidates = [
            $body['data']['user'] ?? null,
            $body['data']['data'] ?? null,
            $body['user'] ?? null,
            $body['data'] ?? null,
            $body['result'] ?? null,
            $body,
        ];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            if (array_is_list($candidate)) {
                $candidate = $candidate[0] ?? null;

                if (! is_array($candidate)) {
                    continue;
                }
            }

            $email = $this->firstString($candidate, ['email', 'email_address', 'alamat_email', 'user_email']);
            $username = $this->firstString($candidate, ['username', 'user_name', 'login']);

            if (! $email && $username && filter_var($username, FILTER_VALIDATE_EMAIL)) {
                $email = $username;
            }

            if (! $email) {
                continue;
            }

            $name = $this->firstString($candidate, ['name', 'nama', 'nama_lengkap', 'full_name', 'display_name', 'nama_user']) ?? $username;
            $nip = $this->firstString($candidate, ['nip', 'nidn', 'nim', 'nomor_induk', 'employee_id']);

            return [
                'email' => strtolower(trim($email)),
                'name' => $name,
                'nip' => $nip,
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private function firstString(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }

            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
        }

        return null;
    }
}
