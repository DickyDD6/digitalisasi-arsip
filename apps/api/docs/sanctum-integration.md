# Integrasi Frontend — Autentikasi Session Laravel Sanctum

Versi dokumen: 2.0 (20 Desember 2026)
Status implementasi: **session-based (cookie) authentication**, bukan Bearer Token.

Dokumen ini menggantikan versi lama yang menyebut Bearer Token, stateless API, dan
penyimpanan token di `localStorage`. Implementasi aktual memakai Laravel Sanctum
dengan guard `web`, session cookie, dan CSRF protection.

---

## 1. Ringkasan arsitektur

- API menggunakan `$middleware->statefulApi()` (`bootstrap/app.php`) sehingga
  request dari domain stateful (`SANCTUM_STATEFUL_DOMAINS`) memakai session cookie.
- Autentikasi memakai guard `web` (`config/sanctum.php`: `'guard' => ['web']`).
- Login **tidak** mengeluarkan Bearer Token. Response login hanya berisi data user.
- Session disimpan di database (`SESSION_DRIVER=database`) dengan cookie
  `HttpOnly`, `SameSite`, dan `Secure` pada production.
- Setiap request tulis (POST/PUT/PATCH/DELETE) harus menyertakan header
  `X-XSRF-TOKEN` dari cookie `XSRF-TOKEN`.
- Endpoint API dilindungi middleware `auth:sanctum` (stateful session).

```mermaid
sequenceDiagram
    participant Dashboard
    participant API
    participant DB

    Dashboard->>API: GET /sanctum/csrf-cookie
    API-->>Dashboard: Set-Cookie XSRF-TOKEN + session
    Dashboard->>API: POST /api/auth/login (email, password) + cookie + X-XSRF-TOKEN
    API->>DB: Verifikasi kredensial
    API-->>Dashboard: 200 { message, data: user } + cookie session baru
    Dashboard->>API: GET /api/documents (cookie session)
    API-->>Dashboard: Data sesuai role/policy
    Dashboard->>API: POST /api/auth/logout + X-XSRF-TOKEN
    API-->>Dashboard: 200 session di-invalidate
```

---

## 2. Konfigurasi environment

### Backend (`apps/api/.env`)

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com

SESSION_DRIVER=database
SESSION_DOMAIN=.example.com
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=none
SESSION_HTTP_ONLY=true

SANCTUM_STATEFUL_DOMAINS=dashboard.example.com
CORS_ALLOWED_ORIGINS=https://dashboard.example.com
```

Catatan:

- `SameSite=none` + `Secure=true` diperlukan bila dashboard dan API berbeda site.
  Bila keduanya satu site, gunakan `SameSite=lax`.
- `SANCTUM_STATEFUL_DOMAINS` berisi host dashboard (tanpa skema), dipisahkan koma.
- `CORS_ALLOWED_ORIGINS` berisi origin lengkap dengan skema.
- Nilai production harus diverifikasi di dashboard Render; nilai di repository
  tidak membuktikan nilai aktual production.

### Frontend (`apps/dashboard`)

Request harus mengirim cookie (`credentials: "include"` pada `fetch` / `withCredentials: true`
pada axios). Tidak ada token yang disimpan di `localStorage`.

---

## 3. Alur autentikasi

1. **Ambil CSRF cookie** — `GET /sanctum/csrf-cookie` (cookie `XSRF-TOKEN`).
2. **Login** — `POST /api/auth/login` dengan `email`, `password`, cookie, dan header
   `X-XSRF-TOKEN`. Server memverifikasi kredensial, meregenerasi session ID, dan
   menyimpan audit log login.
3. **Request terautentikasi** — sertakan cookie session; untuk request tulis sertakan
   `X-XSRF-TOKEN`.
4. **Logout** — `POST /api/auth/logout`; server logout guard `web`, meng-invalidate
   session, meregenerasi CSRF token, dan mencatat audit log.
5. **Ganti password** — session aktif dicabut; user perlu login ulang.

Kegagalan login yang berulang tunduk pada rate limit IP dan lockout akun
(`config/login-security.php`). Respons 401 untuk API berupa JSON
`{"message": "Unauthenticated. Please login first."}`.

---

## 4. Role dan otorisasi

| Role | Kewenangan utama |
|---|---|
| Manager | Manajemen user, semua dokumen, audit log, laporan, pengaturan sistem, backup |
| QC | Melihat dan memverifikasi/menolak dokumen pending |
| Uploader | Upload, melihat, memperbarui, menghapus dokumen miliknya |
| SBAP | Melihat dan mengunduh dokumen berstatus terverifikasi |

Kontrol otorisasi utama ada di backend (policy + query scoping):

- `DocumentPolicy`: akses berdasarkan role, kepemilikan (`uploaded_by`), dan status.
- Uploader hanya melihat/mengubah dokumen miliknya; SBAP hanya dokumen terverifikasi.
- Bulk operation memeriksa izin setiap item.
- `UserPolicy`, `AuditLogPolicy`, `BackupPolicy`, dan policy laporan membatasi aksi
  Manager sesuai kewenangan.
- Script `AuthGuard`/penyembunyian menu di dashboard hanya kontrol UX, bukan batas
  keamanan. API tetap menolak akses tidak sah.

### Alur verifikasi QC/Manager

1. Uploader mengunggah dokumen → status pending, tercatat di audit log.
2. QC/Manager melihat antrean pending dan memanggil `PATCH /api/documents/{id}/verify`.
3. Approve → status terverifikasi; reject → wajib menyertakan alasan penolakan.
4. Perubahan status membuat notifikasi dan audit log. SBAP baru dapat mengakses
   dokumen setelah berstatus terverifikasi.

---

## 5. Alur dokumen, storage, dan backup

- **Upload**: validasi tipe/ukuran di `UploadDocumentRequest`, file disimpan pada
  disk `FILESYSTEM_DISK` (production: `r2`), metadata disimpan di database, dan
  audit log dibuat.
- **Download/view**: `DocumentDownloadController` memeriksa policy, mengambil file
  dari storage, lalu streaming ke klien. Header `Cache-Control: private, no-store`
  dan `Content-Disposition` memakai nama file yang disanitasi.
- **Export CSV**: sel dinetralisasi terhadap formula injection.
- **Backup**: `php artisan backup:run` membuat dump database + file baru + `.env`
  terenkripsi ke disk `r2_backup`, lalu `backup:prune` dan `backup:health`
  dijadwalkan di `routes/console.php`. Lihat `docs/backup-restore-guide.md`.

---

## 6. Security headers, CORS, dan error handling

- Middleware `SecurityHeaders` menambahkan `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, dan
  `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`.
- CORS hanya mengizinkan origin di `CORS_ALLOWED_ORIGINS` dengan credentials aktif.
- `bootstrap/app.php` mengembalikan JSON seragam untuk 401, 403, 404, dan 422 di
  route `api/*`. Detail internal tidak dikirim saat `APP_DEBUG=false`.
- Log aplikasi diredaksi oleh `App\Logging\RedactSensitiveData` (password, token,
  cookie, session, secret).

---

## 7. Troubleshooting

- **419 CSRF token mismatch**: ambil ulang `/sanctum/csrf-cookie`, pastikan cookie
  dan `X-XSRF-TOKEN` sama serta `SANCTUM_STATEFUL_DOMAINS` benar.
- **401 Unauthenticated**: cookie session tidak terkirim (periksa credentials/CORS)
  atau session kedaluwarsa/logout.
- **CORS error**: periksa `CORS_ALLOWED_ORIGINS` dan `supports_credentials`.
- **Cookie tidak tersimpan**: production wajib HTTPS, `SESSION_SECURE_COOKIE=true`,
  dan `SESSION_DOMAIN` sesuai domain dashboard/API.

---

## 8. Yang tidak diimplementasikan

Dokumen ini tidak mengklaim fitur berikut sebagai aktif karena belum
diimplementasikan atau belum diverifikasi: Bearer Token API, autentikasi stateless,
penyimpanan token di `localStorage`, SSO kampus, MFA, dan OAuth pihak ketiga.
