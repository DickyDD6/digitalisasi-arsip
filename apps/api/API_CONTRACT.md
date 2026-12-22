# 📜 API Contract Specification — Digitalisasi Arsip FT Unpas

> **Version:** 4.0.0 (Master Backend Revision)  
> **Base URL:** `http://localhost:8000` (Local) / `https://api-arsip.ft-unpas.ac.id` (Production)  
> **Interactive Swagger UI:** `http://localhost:8000/api/documentation`  
> **Security Level:** Production-Ready (Rate Limiting, Account Lockout, CSRF/Sanctum Auth, RBAC)  
> **Revisi Keamanan:** Phase 7 Batch 1–6 (Desember 2026) — lihat bagian 6.  
> **Revisi SSO:** Login SSO kampus (`POST /api/auth/sso-login`, env `CAMPUS_SSO_*`) — Desember 2026.

---

## 📑 Daftar Isi
1. [Standar Protokol & Autentikasi](#1-standar-protokol--autentikasi)
2. [Format Standar Respons JSON (Envelope)](#2-format-standar-respons-json-envelope)
3. [Daftar Enum & Master Constants](#3-daftar-enum--master-constants)
4. [Spesifikasi Endpoint API](#4-spesifikasi-endpoint-api)
   - [4.1 Autentikasi & Sesi](#41-autentikasi--sesi)
   - [4.2 Notifikasi Sistem (UC-13)](#42-notifikasi-sistem-uc-13)
   - [4.3 Pengaturan Sistem (UC-14)](#43-pengaturan-sistem-uc-14)
   - [4.4 Master Data Prodi & Tipe Dokumen (UC-15)](#44-master-data-prodi--tipe-dokumen-uc-15)
   - [4.5 Manajemen Pengguna (UC-01)](#45-manajemen-pengguna-uc-01)
   - [4.6 Manajemen & Verifikasi Dokumen (UC-04, 06, 07, 08, 10)](#46-manajemen--verifikasi-dokumen-uc-04-06-07-08-10)
   - [4.7 Log Aktivitas / Audit Log (UC-03)](#47-log-aktivitas--audit-log-uc-03)
   - [4.8 Laporan & Analitik Performa QC (UC-09, UC-16)](#48-laporan--analitik-performa-qc-uc-09-uc-16)
   - [4.9 Backup & Verifikasi Restore (Manager)](#49-backup--verifikasi-restore-manager)
5. [Status Code & Penanganan Error](#5-status-code--penanganan-error)
6. [Aturan Keamanan Lintas Endpoint (Batch 1–6 Phase 7)](#6-aturan-keamanan-lintas-endpoint-batch-16-phase-7)

---

## 1. Standar Protokol & Autentikasi

### A. Mekanisme Autentikasi Sesi (SPA / Next.js)
API ini menggunakan **Laravel Sanctum Stateful Session Authentication** dengan perlindungan CSRF.

**Header Wajib untuk Setiap Request:**
```http
Accept: application/json
Content-Type: application/json
X-Requested-With: XMLHttpRequest
X-XSRF-TOKEN: <nilai-dari-cookie-XSRF-TOKEN>
```

Untuk request tulis dari dashboard cross-origin yang tidak bisa membaca cookie `XSRF-TOKEN` milik domain backend, gunakan `GET /api/auth/csrf-token` lalu kirim nilai `csrf_token` pada header `X-CSRF-TOKEN: <csrf_token>` (sebagai pengganti `X-XSRF-TOKEN`).

**Alur Autentikasi SPA:**
1. **Inisialisasi CSRF:** `GET /sanctum/csrf-cookie` (Mendapatkan cookie `XSRF-TOKEN` dan `laravel_session`) atau `GET /api/auth/csrf-token` (token JSON untuk header `X-CSRF-TOKEN`).
2. **Login:** `POST /api/auth/login` dengan `{ "email": "...", "password": "..." }`, atau `POST /api/auth/sso-login` dengan `{ "username": "...", "password": "..." }` untuk akun SSO kampus (tetap memakai sesi cookie yang sama).
3. **Cek Sesi:** `GET /api/auth/me` untuk mendapatkan informasi profil user yang sedang aktif.
4. **Logout:** `POST /api/auth/logout` untuk menghapus sesi dan cookie.
5. **Ubah Password:** `POST /api/auth/change-password` dengan password lama dan password baru (butuh sesi aktif).

**Atribut Cookie Sesi (Production):**
- `HttpOnly`, `Secure` (`SESSION_SECURE_COOKIE=true`), `SameSite=None` (`SESSION_SAME_SITE=none`) agar cookie terkirim lintas origin dashboard–API melalui HTTPS. Untuk local, nilai default `Secure=false` dan `SameSite=lax`.
- Origin dashboard yang boleh memakai sesi harus terdaftar di `SANCTUM_STATEFUL_DOMAINS`; origin yang boleh memanggil API dengan credentials diatur di `CORS_ALLOWED_ORIGINS`.

**Rate Limit & Account Lockout:**
- `POST /api/auth/login`: throttle 75 request/menit per IP (`LOGIN_IP_LIMIT_ATTEMPTS`) + lockout setelah 5 percobaan gagal (`LOGIN_MAX_ATTEMPTS`). Durasi lockout: Manager 5 menit (`LOGIN_LOCKOUT_MANAGER_MINUTES`), role lain 1 menit (`LOGIN_LOCKOUT_DEFAULT_MINUTES`). Lockout → `429` dengan `locked_until`.
- `POST /api/auth/check-email`: throttle 10 request/menit.
- `POST /api/auth/sso-login`: throttle 10 request/menit per IP + lockout setelah 5 percobaan gagal (aturan sama dengan login lokal).
- `GET /api/auth/csrf-token`: throttle 30 request/menit.

**Konfigurasi SSO Kampus (`.env`):**

| Variabel | Wajib | Default | Keterangan |
| :--- | :---: | :--- | :--- |
| `CAMPUS_SSO_URL` | Tidak | `https://unpas.dev/api/sso/login` | Endpoint login SSO kampus. |
| `CAMPUS_SSO_API_KEY` | **Ya** | - | API key dari kampus, dikirim lewat header `X-API-Key`. Bila kosong, endpoint mengembalikan `503`. Jangan commit nilainya. |
| `CAMPUS_SSO_TIMEOUT` | Tidak | `10` | Timeout request ke SSO kampus (detik). |
| `CAMPUS_SSO_USERNAME_FIELD` | Tidak | `username` | Nama field body yang dikirim ke SSO untuk username/email. |
| `CAMPUS_SSO_PASSWORD_FIELD` | Tidak | `password` | Nama field body yang dikirim ke SSO untuk password. |
| `CAMPUS_SSO_AUTO_CREATE` | Tidak | `false` | `false`: akun kampus harus sudah ada di tabel `users`. `true`: user lokal dibuat otomatis saat login SSO pertama. |
| `CAMPUS_SSO_DEFAULT_ROLE` | Tidak | `uploader` | Role user baru saat `CAMPUS_SSO_AUTO_CREATE=true` (`manager`/`uploader`/`qc`/`sbap`). |

Nilai `CAMPUS_SSO_API_KEY` tidak pernah dikirim ke dashboard, tidak ditulis di log, dan hanya dipakai backend saat memanggil endpoint SSO.

### B. Matriks Hak Akses (Role-Based Access Control)
| Role | Deskripsi & Hak Akses |
| :--- | :--- |
| **`manager`** | Full Access: Manajemen user, system settings, master data, seluruh dokumen (termasuk ubah metadata dokumen dengan status apa pun), laporan, analitik QC, audit log, backup database/arsip, dan verifikasi restore. |
| **`uploader`** | Upload dokumen baru, edit & hapus dokumen milik sendiri yang berstatus ditolak (*rejected*), melihat notifikasi sendiri. |
| **`qc`** | Melihat antrean verifikasi dokumen (*pending*), memverifikasi/menolak dokumen dengan catatan revisi, melihat notifikasi. |
| **`sbap`** | Mencari, melihat detail, dan mengunduh (*single/bulk ZIP*) dokumen yang telah berstatus terverifikasi (*verified*). |

---

## 2. Format Standar Respons JSON (Envelope)

### A. Respons Sukses Single Object / Resource
```json
{
  "message": "Operasi berhasil dilakukan.",
  "data": { ... }
}
```

### B. Respons Sukses List dengan Pagination
```json
{
  "message": "Daftar berhasil diambil.",
  "data": [
    { ... },
    { ... }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 5,
    "per_page": 15,
    "total": 72
  }
}
```

> [!NOTE]
> Bentuk **baku** respons sukses adalah `{ message, data }` (dan `meta` bila paginasi), **tanpa** field `status`.
> Hanya beberapa endpoint master-data (`GET/POST /api/prodis`, `GET /api/document-types`, `GET/PUT /api/system-settings`) yang **tambahan** menyertakan `"status": "success"`. Klien tidak boleh bergantung pada keberadaan field `status`. 

### C. Respons Validasi Gagal (HTTP 422 Unprocessable Entity)
```json
{
  "message": "The given data was invalid.",
  "errors": {
    "email": [
      "Email sudah terdaftar dalam sistem."
    ],
    "file": [
      "Ukuran file tidak boleh melebihi 5MB."
    ]
  }
}
```

### D. Respons Error Umum (HTTP 400, 401, 403, 404, 409, 429, 500)
```json
{
  "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

Pesan error yang dikembalikan ke klien diseragamkan oleh `bootstrap/app.php`:
- `401`: `Unauthenticated. Please login first.`
- `403`: `Anda tidak memiliki izin untuk melakukan aksi ini.`
- `404`: `<Model> tidak ditemukan.` (mis. `Document tidak ditemukan.`)
- `422`: `{ "message": "...", "errors": { ... } }`
- `409`: konflik sumber daya (mis. nama file dokumen sudah dipakai, backup sedang berjalan).
- `500`: pesan umum tanpa detail internal (`APP_DEBUG=false`); detail teknis hanya dicatat di log server yang diredaksi.

**Header Keamanan pada Respons API:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`.

---

## 3. Daftar Enum & Master Constants

### `UserRole`
* `manager` — Administrator / Kepala Bagian
* `uploader` — Staf Pengunggah Arsip Prodi
* `qc` — Staf Quality Control / Verifikator
* `sbap` — Staf Bagian Administrasi Akademik

### `DocumentType`
* `nilai` — Berkas Nilai Mata Kuliah
* `transkrip` — Transkrip Akademik
* `ijazah` — Salinan Ijazah
* `berita_acara_sidang` — Berita Acara Sidang Sarjana (BAS)

### `DocumentStatus`
* `menunggu verifikasi` — Baru diunggah / Menunggu tinjauan QC
* `terverifikasi` — Disetujui oleh QC / Manager
* `tidak terverifikasi` — Ditolak oleh QC / Memerlukan perbaikan

> [!NOTE]
> Nilai enum disimpan **dengan spasi** (contoh: `menunggu verifikasi`), bukan underscore. Gunakan nilai persis ini saat mengirim `status` (query filter maupun body verifikasi). Namun pada **respons** objek dokumen, field `status` ditampilkan sebagai **label** berhuruf kapital di awal (contoh: `"Tidak Terverifikasi"`), bukan nilai enum mentah.

---

## 4. Spesifikasi Endpoint API

---

### 4.1 Autentikasi & Sesi

#### `GET /api/auth/csrf-token`
* **Deskripsi:** Mengembalikan CSRF token sesi aktif dalam bentuk JSON agar dashboard cross-origin dapat mengirim header `X-CSRF-TOKEN` tanpa membaca cookie `XSRF-TOKEN` milik domain backend. Throttle 30 request/menit.
* **Akses:** Public (tetap memerlukan sesi stateful; origin harus ada di `SANCTUM_STATEFUL_DOMAINS`).
* **Response 200 OK:**
```json
{
  "csrf_token": "Jb2kcsrftokenexample"
}
```
* **Response 400 Bad Request:** Sesi tidak tersedia untuk origin ini.
```json
{
  "message": "Sesi tidak tersedia untuk origin ini."
}
```
* **Response 429 Too Many Requests:** Melebihi 30 request/menit.

#### `POST /api/auth/login`
* **Deskripsi:** Autentikasi pengguna ke dalam sistem (Proteksi rate limit 75 req/menit per IP & account lockout 5x failed).
* **Akses:** Public
* **Request Body:**
```json
{
  "email": "manager@test.com",
  "password": "password123"
}
```
* **Response 200 OK:**
```json
{
  "message": "Login berhasil.",
  "data": {
    "user": {
      "id": 1,
      "name": "Manager Akademik",
      "email": "manager@test.com",
      "nip": "198001012005011001",
      "role": "manager",
      "last_seen_at": "2026-08-21T01:00:00.000000Z",
      "created_at": "2026-01-14T04:00:00.000000Z",
      "updated_at": "2026-08-21T01:00:00.000000Z"
    }
  }
}
```
* **Response 422 Unprocessable Entity** (kredensial salah; sesi tidak dibuat, `remaining_attempts` menunjukkan sisa percobaan sebelum akun dikunci):
```json
{
  "message": "Email atau password salah.",
  "errors": {
    "email": ["Email atau password salah."]
  },
  "remaining_attempts": 4
}
```
* **Response 429 Too Many Requests** (akun terkunci sementara):
```json
{
  "message": "Terlalu banyak percobaan login. Akun dikunci sementara.",
  "errors": {
    "email": ["Akun Anda dikunci hingga 2026-12-21 10:05:00. Silakan coba lagi setelah 5 menit."]
  },
  "locked_until": "2026-12-21T10:05:00+07:00"
}
```
* **Catatan:** Login berhasil mengosongkan hitungan percobaan gagal dan meregenerasi session ID. Percobaan login (gagal/berhasil/lockout) dicatat di audit log.

#### `POST /api/auth/sso-login`
* **Deskripsi:** Login memakai akun SSO kampus. Backend meneruskan `username` dan `password` ke `CAMPUS_SSO_URL` dengan header `X-API-Key: <CAMPUS_SSO_API_KEY>`. Bila SSO sukses, backend mencari user lokal berdasarkan email (case-insensitive), lalu NIP. Sesi yang dibuat sama dengan login lokal (cookie Sanctum).
* **Akses:** Public (throttle 10 request/menit per IP + lockout 5 percobaan gagal).
* **Prasyarat:** `CAMPUS_SSO_API_KEY` terisi di `.env`; akun kampus harus sudah terdaftar di tabel `users` dengan email/NIP yang sama, kecuali `CAMPUS_SSO_AUTO_CREATE=true`.
* **Request Body:**
```json
{
  "username": "nama@unpas.ac.id",
  "password": "password-kampus"
}
```
* **Response 200 OK:** bentuk sama dengan `POST /api/auth/login` (berisi `message` dan `data.user`).
```json
{
  "message": "Login berhasil.",
  "data": {
    "user": {
      "id": 2,
      "name": "Budi Kampus",
      "email": "budi@unpas.ac.id",
      "nip": "1234567890",
      "role": "uploader",
      "created_at": "2026-01-14T04:00:00.000000Z",
      "updated_at": "2026-08-21T01:00:00.000000Z"
    }
  }
}
```
* **Response 403 Forbidden** (kredensial SSO valid, tetapi email/NIP belum terdaftar dan `CAMPUS_SSO_AUTO_CREATE=false`):
```json
{
  "message": "Akun SSO Anda belum terdaftar di sistem. Hubungi Manager untuk mendaftarkan akun."
}
```
* **Response 422 Unprocessable Entity** (username/password SSO salah atau field tidak valid; sesi tidak dibuat):
```json
{
  "message": "Username atau password SSO salah.",
  "errors": {
    "username": ["Username atau password SSO salah."]
  },
  "remaining_attempts": 4
}
```
* **Response 429 Too Many Requests:** akun terkunci sementara atau melebihi throttle 10 request/menit.
* **Response 502 Bad Gateway:** respons SSO sukses tetapi tidak berisi email/identitas yang dikenali, atau respons bukan JSON.
* **Response 503 Service Unavailable:** `CAMPUS_SSO_API_KEY`/URL belum diisi, API key ditolak SSO kampus (upstream `401` dengan pesan `API Key`), atau layanan SSO kampus tidak dapat dihubungi / mengembalikan error.
```json
{
  "message": "Login SSO kampus belum dikonfigurasi. Hubungi administrator."
}
```
* **Catatan:** Password kampus tidak pernah disimpan atau ditulis ke log. Percobaan gagal dicatat di `login_attempts` dan audit log dengan `metadata.method = sso`. Pada login sukses, `method = sso` juga dicatat di audit log.

#### `POST /api/auth/check-email`
* **Deskripsi:** Memeriksa apakah email tersedia atau sudah digunakan.
* **Akses:** Public
* **Request Body:** `{ "email": "user@test.com" }`
* **Response 200 OK:**
```json
{
  "available": true,
  "message": "Email tersedia."
}
```

#### `GET /api/auth/me`
* **Deskripsi:** Mengambil informasi profil pengguna yang sedang login.
* **Akses:** Authenticated
* **Response 200 OK:**
```json
{
  "message": "Profil pengguna berhasil diambil.",
  "data": {
    "id": 1,
    "name": "Manager Akademik",
    "email": "manager@test.com",
    "nip": "198001012005011001",
    "role": "manager",
    "last_seen_at": "2026-08-21T01:00:00.000000Z"
  }
}
```

#### `POST /api/auth/logout`
* **Deskripsi:** Mengakhiri sesi pengguna aktif dan menginvaliasi session cookie.
* **Akses:** Authenticated
* **Response 200 OK:**
```json
{
  "message": "Logout berhasil."
}
```

#### `POST /api/auth/change-password`
* **Deskripsi:** Mengubah password pengguna yang sedang login. Password lama wajib benar. Sesi yang sedang aktif tetap berlaku setelah password diubah.
* **Akses:** Authenticated (semua role)
* **Request Body:**
```json
{
  "current_password": "password",
  "password": "PasswordBaru123",
  "password_confirmation": "PasswordBaru123"
}
```
* **Aturan Validasi:**
  * `current_password`: required, string, harus cocok dengan password saat ini (dicek di controller, bukan di FormRequest).
  * `password`: required, string, minimal 8 karakter, harus sama dengan `password_confirmation`, dan harus berbeda dari `current_password`.
* **Response 200 OK:**
```json
{
  "message": "Password berhasil diubah."
}
```
* **Response 422** (password lama salah):
```json
{
  "message": "Password lama tidak sesuai.",
  "errors": {
    "current_password": [
      "Password lama tidak sesuai."
    ]
  }
}
```
* **Response 422** (validasi field gagal):
```json
{
  "message": "Password baru minimal 8 karakter. (pesan mengikuti jenis kesalahan)",
  "errors": {
    "password": [
      "Password baru minimal 8 karakter."
    ]
  }
}
```
  * Pesan lain: `Password lama wajib diisi.`, `Password baru wajib diisi.`, `Konfirmasi password baru tidak cocok.`, `Password baru harus berbeda dari password lama.`
* **Response 401 Unauthenticated:** Sesi tidak aktif.
* **Catatan:** Perubahan dicatat di audit log dengan action `change_password` (`user_id`, `email`, `ip_address`).

---

### 4.2 Notifikasi Sistem (UC-13)

#### `GET /api/notifications`
* **Deskripsi:** Mengambil daftar notifikasi pengguna terautentikasi.
* **Akses:** Authenticated
* **Query Params:**
  * `unread_only` (optional, boolean): `true`/`false`/`1`/`0` untuk hanya menampilkan yang belum dibaca. Nilai lain → `422`.
  * `search` (optional, string): pencarian teks, maksimal 255 karakter; terlalu panjang → `422`.
  * `per_page` (optional, integer): default `15`, minimal `1`, nilai di atas `100` di-cap ke `100`; nilai tidak valid → `422`.
  * `page` (optional, integer): default `1`, minimal `1`; nilai tidak valid → `422`.
* **Catatan `action_url`:** hanya path internal yang diizinkan (diawali satu `/`). URL eksternal, `//host`, backslash, karakter kontrol, encoded separator, dan path traversal (`..`) dikembalikan sebagai `null`.
* **Response 200 OK:**
```json
{
  "message": "Daftar notifikasi berhasil diambil.",
  "data": [
    {
      "id": "d3b07384-d113-4a18-971c-99d821217e94",
      "user_id": 2,
      "title": "Dokumen Diverifikasi",
      "message": "Dokumen 'Nilai_Pemrograman_Web.pdf' telah diverifikasi dan disetujui.",
      "type": "document_verified",
      "action_url": "/documents/12",
      "read_at": null,
      "created_at": "2026-08-21T00:30:00.000000Z",
      "updated_at": "2026-08-21T00:30:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1,
    "unread_count": 1
  }
}
```

#### `GET /api/notifications/unread-count`
* **Deskripsi:** Mengambil jumlah total notifikasi yang belum dibaca untuk badge navbar.
* **Akses:** Authenticated
* **Response 200 OK:**
```json
{
  "message": "Jumlah notifikasi belum dibaca berhasil diambil.",
  "unread_count": 3
}
```

#### `PATCH /api/notifications/{id}/read` (juga menerima `POST`)
* **Deskripsi:** Menandai 1 notifikasi spesifik sebagai sudah dibaca (`read_at` diisi timestamp). Route menerima `PATCH` maupun `POST`.
* **Akses:** Authenticated (Hanya pemilik notifikasi)
* **Response 200 OK:**
```json
{
  "message": "Notifikasi berhasil ditandai sebagai sudah dibaca.",
  "data": {
    "id": "d3b07384-d113-4a18-971c-99d821217e94",
    "read_at": "2026-08-21T01:10:00.000000Z"
  }
}
```

#### `POST /api/notifications/mark-all-read`
* **Deskripsi:** Menandai seluruh notifikasi milik pengguna menjadi sudah dibaca.
* **Akses:** Authenticated
* **Response 200 OK:**
```json
{
  "message": "Semua notifikasi berhasil ditandai sebagai sudah dibaca."
}
```

#### `DELETE /api/notifications/{id}`
* **Deskripsi:** Menghapus satu notifikasi.
* **Akses:** Authenticated (Hanya pemilik notifikasi)
* **Response 200 OK:**
```json
{
  "message": "Notifikasi berhasil dihapus."
}
```

---

### 4.3 Pengaturan Sistem (UC-14)

#### `GET /api/system-settings`
* **Deskripsi:** Mengambil konfigurasi sistem dalam bentuk key-value map dan array detail.
* **Akses:** Authenticated
* **Query Params:** `group` (optional, string, maks. 50 karakter; nilai tidak valid → `422`): Filter nama grup (contoh: `upload`, `app`).
* **Response 200 OK:**
```json
{
  "status": "success",
  "data": {
    "max_upload_size_mb": "10",
    "allowed_file_types": "pdf",
    "app_name": "Digitalisasi Arsip FT Unpas",
    "notification_email_enabled": "true"
  },
  "details": [
    {
      "id": 1,
      "key": "max_upload_size_mb",
      "value": "10",
      "group_name": "upload",
      "description": "Maksimal ukuran upload berkas dalam MB",
      "updated_by": 1,
      "updated_at": "2026-08-21T00:00:00.000000Z"
    }
  ]
}
```

#### `PUT /api/system-settings`
* **Deskripsi:** Memperbarui kumpulan pengaturan sistem secara massal.
* **Akses:** Manager only (`role: manager`)
* **Request Body:**
```json
{
  "settings": [
    { "key": "max_upload_size_mb", "value": "15" },
    { "key": "notification_email_enabled", "value": "true" }
  ]
}
```
* **Validasi:**
  * `settings` wajib array 1–50 item; `key` wajib unik, string, dan terdaftar di `system_settings` (key yang di-seed: `max_upload_size_mb`, `allowed_file_types`, `app_name`, `notification_email_enabled`). Key yang tidak ada di tabel → `422`.
  * `value` wajib string (maks. 500 karakter) dengan aturan per key:
    * `max_upload_size_mb`: bilangan bulat `1`–`100`.
    * `allowed_file_types`: daftar token dipisah koma, tanpa token kosong/duplikat, hanya `pdf`, `jpg`, `jpeg`, `png`.
    * `app_name`: string 1–100 karakter.
    * `notification_email_enabled`: salah satu dari `true`, `false`, `1`, `0`.
  * Pelanggaran validasi → `422`; role selain Manager → `403`.
* **Response 200 OK:**
```json
{
  "status": "success",
  "message": "Pengaturan sistem berhasil diperbarui.",
  "data": [
    {
      "id": 1,
      "key": "max_upload_size_mb",
      "value": "15",
      "group_name": "upload",
      "updated_by": 1,
      "updated_at": "2026-08-21T01:15:00.000000Z"
    }
  ]
}
```

---

### 4.4 Master Data Prodi & Tipe Dokumen (UC-15)

#### `GET /api/prodis`
* **Deskripsi:** Mengambil daftar program studi aktif di Fakultas Teknik.
* **Akses:** Authenticated
* **Response 200 OK:**
```json
{
  "status": "success",
  "data": [
    { "id": 1, "code": "IF", "name": "Teknik Informatika", "degree": "S1", "is_active": true },
    { "id": 2, "code": "TP", "name": "Teknologi Pangan", "degree": "S1", "is_active": true },
    { "id": 3, "code": "TI", "name": "Teknik Industri", "degree": "S1", "is_active": true },
    { "id": 4, "code": "TM", "name": "Teknik Mesin", "degree": "S1", "is_active": true },
    { "id": 5, "code": "TL", "name": "Teknik Lingkungan", "degree": "S1", "is_active": true },
    { "id": 6, "code": "PWK", "name": "Perencanaan Wilayah dan Kota", "degree": "S1", "is_active": true }
  ]
}
```

#### `POST /api/prodis`
* **Deskripsi:** Menambahkan program studi baru ke master data.
* **Akses:** Manager only
* **Request Body:**
```json
{
  "code": "TS",
  "name": "Teknik Sipil",
  "degree": "S1",
  "is_active": true
}
```
* **Response 201 Created:**
```json
{
  "status": "success",
  "message": "Program Studi berhasil ditambahkan.",
  "data": {
    "id": 7,
    "code": "TS",
    "name": "Teknik Sipil",
    "degree": "S1",
    "is_active": true,
    "created_at": "2026-08-21T01:20:00.000000Z",
    "updated_at": "2026-08-21T01:20:00.000000Z"
  }
}
```

#### `GET /api/document-types`
* **Deskripsi:** Mengambil daftar jenis dokumen yang didukung sistem.
* **Akses:** Authenticated
* **Response 200 OK:**
```json
{
  "status": "success",
  "data": [
    { "id": 1, "code": "nilai", "name": "Nilai", "requires_verification": true },
    { "id": 2, "code": "transkrip", "name": "Transkrip", "requires_verification": true },
    { "id": 3, "code": "ijazah", "name": "Ijazah", "requires_verification": true },
    { "id": 4, "code": "berita_acara_sidang", "name": "Berita Acara Sidang", "requires_verification": true }
  ]
}
```

---

### 4.5 Manajemen Pengguna (UC-01)

#### `GET /api/users`
* **Deskripsi:** Mengambil daftar seluruh staf pengguna sistem dengan filter dan paginasi.
* **Akses:** Manager only
* **Query Params:** `role` (enum `manager`/`uploader`/`qc`/`sbap`; nilai lain → `422`), `search` (string maks. 255), `per_page` (integer ≥ 1, di-cap 100), `page` (integer ≥ 1). Parameter tidak valid → `422`.
* **Response 200 OK:**
```json
{
  "message": "Daftar pengguna berhasil diambil.",
  "data": [
    {
      "id": 2,
      "name": "Staf Uploader IF",
      "email": "uploader_if@test.com",
      "nip": "198502022010011002",
      "role": "uploader",
      "last_seen_at": "2026-08-21T01:05:00.000000Z",
      "created_at": "2026-01-14T04:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 2,
    "per_page": 15,
    "total": 18
  }
}
```

#### `GET /api/users/statistics`
* **Deskripsi:** Ringkasan statistik jumlah total, staf aktif (login dalam 30 hari), dan staf baru.
* **Akses:** Manager only
* **Response 200 OK:**
```json
{
  "message": "Statistik pengguna berhasil diambil.",
  "data": {
    "total_users": 18,
    "active_users": 14,
    "new_users": 2
  }
}
```

#### `POST /api/users`
* **Deskripsi:** Membuat akun staf baru.
* **Akses:** Manager only
* **Request Body:**
```json
{
  "name": "Staf QC Baru",
  "email": "qc_baru@test.com",
  "nip": "199003032015011003",
  "password": "Password123!",
  "role": "qc"
}
```
* **Validasi:** `name` required maks. 255; `email` required, format email, unik (`422`); `nip` opsional, maks. 50, unik (`422`); `password` required minimal 8 karakter (`422`); `role` required salah satu enum.
* **Response 201 Created**

#### `POST /api/users/delete-multiple`
* **Deskripsi:** Menghapus beberapa pengguna sekaligus (proteksi: manager tidak bisa menghapus akun sendiri). Atomik: jika salah satu user masih memiliki dokumen, seluruh penghapusan dibatalkan.
* **Akses:** Manager only
* **Request Body:** `{ "ids": [5, 6, 7] }`
* **Response 200 OK:**
```json
{
  "message": "3 pengguna berhasil dihapus."
}
```
* **Response 422** (salah satu user masih memiliki dokumen — arsip institusi tidak boleh ikut terhapus):
```json
{
  "message": "Pengguna masih memiliki 2 dokumen dan tidak dapat dihapus.",
  "errors": { "user_id": ["Pengguna masih memiliki 2 dokumen dan tidak dapat dihapus."] }
}
```

#### `GET /api/users/{id}`
* **Deskripsi:** Mengambil detail satu pengguna berdasarkan ID.
* **Akses:** Manager only
* **Response 200 OK:**
```json
{
  "message": "Detail pengguna berhasil diambil.",
  "data": {
    "id": 2,
    "name": "Staf Uploader IF",
    "email": "uploader_if@test.com",
    "nip": "198502022010011002",
    "role": "uploader",
    "last_seen_at": "2026-08-21T01:05:00.000000Z",
    "created_at": "2026-01-14T04:00:00.000000Z"
  }
}
```

#### `PUT /api/users/{id}`
* **Deskripsi:** Memperbarui data akun staf (nama, email, nip, role, dan opsional password).
* **Akses:** Manager only
* **Request Body:**
```json
{
  "name": "Staf QC Diperbarui",
  "email": "qc_baru@test.com",
  "nip": "199003032015011003",
  "role": "qc",
  "password": "PasswordBaru123!"
}
```
* **Validasi:** semua field opsional (minimal satu dikirim); `password` bila diisi minimal 8 karakter; `email`/`nip` unik terhadap user lain → `422`.
* **Response 200 OK:**
```json
{
  "message": "Pengguna berhasil diperbarui.",
  "data": {
    "id": 2,
    "name": "Staf QC Diperbarui",
    "email": "qc_baru@test.com",
    "nip": "199003032015011003",
    "role": "qc"
  }
}
```

#### `DELETE /api/users/{id}`
* **Deskripsi:** Menghapus satu akun pengguna (dengan proteksi: manager tidak dapat menghapus akun sendiri, akan mengembalikan 422). User yang masih memiliki dokumen arsip **tidak dapat dihapus** (422) — dokumen institusi tidak boleh terhapus bersama akun uploader-nya.
* **Akses:** Manager only
* **Response 200 OK:**
```json
{
  "message": "Pengguna berhasil dihapus."
}
```
* **Response 422** (user masih memiliki dokumen):
```json
{
  "message": "Pengguna masih memiliki 2 dokumen dan tidak dapat dihapus.",
  "errors": { "user_id": ["Pengguna masih memiliki 2 dokumen dan tidak dapat dihapus."] }
}
```

---

### 4.6 Manajemen & Verifikasi Dokumen (UC-04, 06, 07, 08, 10)

#### `GET /api/documents`
* **Deskripsi:** Mengambil daftar dokumen arsip dengan dukungan multi-kriteria filtering lengkap.
* **Akses:** Authenticated (Manager/QC melihat semua status, Uploader hanya melihat dokumen miliknya, **SBAP hanya melihat metadata dokumen berstatus `terverifikasi`** — filter `status` dari request diabaikan untuk SBAP).
* **Validasi Query:** parameter filter divalidasi ketat (contoh: `date_from`/`date_to` harus tanggal valid dan `date_to` ≥ `date_from`, `per_page`/`page` integer ≥ 1 dengan `per_page` di-cap 100, panjang teks maks. 255); nilai tidak valid → `422`.
* **Query Params:**
  * `document_type`: `nilai` | `transkrip` | `ijazah` | `berita_acara_sidang`
  * `prodi`: Nama prodi (contoh: `Teknik Informatika`)
  * `status`: `menunggu verifikasi` | `terverifikasi` | `tidak terverifikasi`
  * `tahun_ajaran`: (contoh: `2024/2025`)
  * `mata_kuliah`: (pencarian teks mata kuliah)
  * `tahun_lulus`: (contoh: `2024`)
  * `npm`: (NPM mahasiswa)
  * `date_from`, `date_to`: Rentang tanggal upload
  * `search`: Pencarian umum
  * `per_page`, `page`
* **Response 200 OK:** List dokumen + `meta` paginasi.

#### `GET /api/documents/pending`
* **Deskripsi:** Antrean dokumen yang sedang menunggu verifikasi QC (diurutkan secara FIFO / terlama dulu).
* **Akses:** QC & Manager
* **Response 200 OK:** List dokumen dengan status `menunggu verifikasi`.

#### `GET /api/documents/statistics`
* **Deskripsi:** Statistik dokumen total, terverifikasi, pending, ditolak, dan breakdown per tipe dokumen.
* **Akses:** Manager, QC & Uploader (SBAP mendapat **403** sampai ada keputusan bisnis berbeda).
* **Response 200 OK:**
```json
{
  "message": "Statistik dokumen berhasil diambil.",
  "data": {
    "total_documents": 240,
    "verified_documents": 190,
    "pending_documents": 35,
    "rejected_documents": 15,
    "by_document_type": {
      "nilai": 120,
      "transkrip": 50,
      "ijazah": 45,
      "berita_acara_sidang": 25
    }
  }
}
```

#### `POST /api/documents` (Upload Dokumen)
* **Deskripsi:** Mengunggah berkas arsip PDF baru beserta metadata wajibnya.
* **Akses:** Uploader & Manager
* **Content-Type:** `multipart/form-data`
* **Form Fields:**
  * `file` (required; format sesuai `allowed_file_types`, default hanya PDF; ukuran 1 KB–`max_upload_size_mb` MB dari system settings; bila hanya PDF, isi file wajib memiliki tanda tangan PDF valid)
  * `document_type` (`nilai` | `transkrip` | `ijazah` | `berita_acara_sidang`, required)
  * `prodi` (enum Prodi, required)
  * *Metadata Dokumen Nilai:* `tahun_ajaran`, `mata_kuliah`, `kelas` (required jika tipe `nilai`, maks. 255)
  * *Metadata Ijazah/Transkrip/BAS:* `tahun_lulus`, `npm` (required jika tipe `ijazah`/`transkrip`/`berita_acara_sidang`, maks. 255)
* **Response 201 Created**
* **Response 409 Conflict** (nama file sudah dipakai dokumen aktif lain; pembanding case-insensitive dan trim):
```json
{
  "message": "Dokumen dengan nama file 'Nilai_Struktur_Data.pdf' sudah ada."
}
```
* **Response 422:** metadata duplikat (`errors.duplicate`), format/ukuran/tanda tangan file tidak valid, atau field wajib kosong.

#### `GET /api/documents/{id}`
* **Deskripsi:** Mengambil detail satu dokumen beserta relasi uploader dan verifier.
* **Akses:** Authenticated (policy `view`: Uploader hanya dokumen miliknya; Manager/QC semua status; **SBAP hanya dokumen berstatus `terverifikasi`** — 403 untuk status lain).
* **Response 200 OK:**
```json
{
  "message": "Detail dokumen berhasil diambil.",
  "data": { "id": 12, "file_name": "Nilai_Struktur_Data.pdf", "status": "Menunggu Verifikasi" }
}
```

#### `PUT /api/documents/{id}`
* **Deskripsi:** Memperbarui metadata dokumen. File dan `document_type` tidak dapat diubah. `verification_note` tidak dapat diubah melalui endpoint ini; setelah update berhasil, status selalu direset ke `menunggu verifikasi` dan metadata verifikasi (`verified_by`, `verified_at`, `verification_note`) dikosongkan.
* **Akses:**
  * **Manager**: boleh mengubah dokumen dengan status apa pun (`menunggu verifikasi`, `terverifikasi`, `tidak terverifikasi`).
  * **Uploader**: hanya dokumen miliknya sendiri **dan** berstatus `tidak terverifikasi`. Dokumen miliknya yang berstatus `menunggu verifikasi` atau `terverifikasi` menghasilkan `422`. Dokumen milik user lain menghasilkan `403`.
  * **QC & SBAP**: `403 Forbidden`.
* **Field yang dapat diubah (semua opsional, minimal satu):**
  * Semua jenis dokumen: `prodi` (harus salah satu nilai enum `Prodi`).
  * `nilai`: `tahun_ajaran`, `mata_kuliah`, `kelas`.
  * `ijazah`, `transkrip`, `berita_acara_sidang`: `npm`, `tahun_lulus`.
  * `file` dan `document_type` ditolak dengan `422` bila dikirim.
* **Request Body (contoh dokumen `nilai`):**
```json
{
  "prodi": "Teknik Informatika",
  "tahun_ajaran": "2024/2025",
  "mata_kuliah": "Struktur Data",
  "kelas": "A"
}
```
* **Response 200 OK:**
```json
{
  "message": "Dokumen berhasil diperbarui. Status direset ke menunggu verifikasi.",
  "data": { "id": 12, "status": "Menunggu Verifikasi", "verified_at": null }
}
```
* **Response 422 Unprocessable Entity (contoh):**
```json
{
  "message": "Dokumen yang sedang menunggu verifikasi tidak dapat diperbarui.",
  "errors": { "document": ["Dokumen yang sedang menunggu verifikasi tidak dapat diperbarui."] }
}
```
  * Metadata yang bentrok dengan dokumen lain (kombinasi unik yang sama) menghasilkan `422` dengan `errors.duplicate`, misalnya "Dokumen nilai dengan kombinasi tahun ajaran, prodi, mata kuliah, dan kelas yang sama sudah ada."
  * `errors.prodi` terisi bila nilai `prodi` bukan enum yang valid.
* **Audit:** Action `update_document` dicatat di audit log berisi field yang diubah dan `status_reset: menunggu verifikasi`.
* **State transition:**
```text
menunggu verifikasi / terverifikasi / tidak terverifikasi
      ↓  (update metadata, Manager)
menunggu verifikasi

tidak terverifikasi
      ↓  (update metadata, Uploader pemilik)
menunggu verifikasi
```

#### `DELETE /api/documents/{id}`
* **Deskripsi:** Menghapus dokumen secara *soft-delete* (pindah ke tempat sampah). Hanya dokumen berstatus `tidak terverifikasi` yang dapat dihapus.
* **Akses:** Uploader (dokumen miliknya) & Manager
* **Response 200 OK:**
```json
{
  "message": "Dokumen berhasil dihapus."
}
```

#### `POST /api/documents/delete-multiple`
* **Deskripsi:** Menghapus beberapa dokumen sekaligus secara *soft-delete*. Hanya dokumen berstatus `tidak terverifikasi` yang dapat dihapus.
* **Akses:** Uploader (dokumen miliknya) & Manager
* **Request Body:** `{ "ids": [5, 6, 7] }` (1–50 ID, unik, bilangan bulat positif)
* **Validasi:** `ids` kosong, lebih dari 50 item, duplikat, atau bukan bilangan bulat positif → `422`; ID yang tidak ada → `422`. Otorisasi tetap diperiksa untuk setiap dokumen.
* **Response 200 OK:**
```json
{
  "message": "3 dokumen berhasil dihapus.",
  "deleted_count": 3
}
```

#### `PATCH /api/documents/{id}/verify` (Verifikasi Dokumen - UC-08)
* **Deskripsi:** Melakukan verifikasi dokumen (menyetujui atau menolak dengan catatan perbaikan). Otomatis memicu pembuatan notifikasi untuk uploader terkait.
* **Akses:** QC & Manager
* **Aturan `verification_note`:**
  * Jika `status` = `tidak terverifikasi` (ditolak), `verification_note` **wajib diisi** dan tidak boleh `null`, string kosong, atau hanya spasi. Pelanggaran menghasilkan `422` dan status dokumen tidak berubah.
  * Jika `status` = `terverifikasi` (disetujui), `verification_note` opsional.
* **Request Body:**
```json
{
  "status": "tidak terverifikasi",
  "verification_note": "Stempel dekanat pada lembar kedua buram, mohon scan ulang berkas asli."
}
```
* **Response 200 OK:** (field `status` pada objek data berupa **label**, contoh `Tidak Terverifikasi`)
```json
{
  "message": "Dokumen ditolak.",
  "data": {
    "id": 12,
    "status": "Tidak Terverifikasi",
    "verification_note": "Stempel dekanat pada lembar kedua buram, mohon scan ulang berkas asli.",
    "verified_by_name": "QC Verifikator 1",
    "verified_at": "2026-08-21T01:25:00.000000Z"
  }
}
```
> `message` bernilai `"Dokumen berhasil diverifikasi."` bila `status` permintaan adalah `terverifikasi`, dan `"Dokumen ditolak."` bila `tidak terverifikasi`.

* **Response 422 Unprocessable Entity** (penolakan tanpa alasan yang valid):
```json
{
  "message": "Alasan penolakan wajib diisi.",
  "errors": {
    "verification_note": [
      "Alasan penolakan wajib diisi."
    ]
  }
}
```

#### `POST /api/documents/{id}/revoke-verification` (Batalkan Verifikasi)
* **Deskripsi:** Membatalkan verifikasi dokumen yang sudah `terverifikasi` — untuk koreksi human error (QC salah verifikasi, uploader salah unggah, atau dokumen perlu diperbaiki setelah disetujui). Status dikembalikan ke `menunggu verifikasi` dan seluruh metadata verifikasi (`verified_by`, `verified_at`, `verification_note`) dibersihkan, sehingga uploader dapat merevisi dokumen dan QC/Manager dapat memverifikasi ulang. Dokumen tetap aktif dan file fisik tidak diubah.
* **Akses:** Manager only (role lain → `403 Forbidden`)
* **Request Body (opsional):**
```json
{
  "reason": "Dokumen yang diverifikasi tidak sesuai."
}
```
  * `reason`: *optional*, string, maksimal 500 karakter. Dicatat di audit log bila diisi.
* **State transition:**
```text
terverifikasi
      ↓  (revoke, Manager)
menunggu verifikasi
```
  * `verified_by = null`, `verified_at = null`, `verification_note = null`
* **Audit:** Action `revoke_verification` dicatat di audit log (user manager, `document_id`, `old_status: terverifikasi`, `new_status: menunggu verifikasi`, `reason` bila ada, waktu aksi).
* **Response 200 OK:**
```json
{
  "message": "Verifikasi dokumen berhasil dibatalkan. Status dikembalikan ke menunggu verifikasi.",
  "data": {
    "id": 12,
    "status": "Menunggu Verifikasi",
    "verified_by_name": null,
    "verified_at": null,
    "verification_note": null
  }
}
```
* **Response 403 Forbidden** (bukan Manager):
```json
{
  "message": "This action is unauthorized."
}
```
* **Response 404 Not Found:** Dokumen tidak ditemukan.
* **Response 422 Unprocessable Entity** (dokumen tidak berstatus `terverifikasi` — mis. masih `menunggu verifikasi` atau sudah `tidak terverifikasi`):
```json
{
  "message": "Hanya dokumen dengan status terverifikasi yang dapat dibatalkan verifikasinya.",
  "errors": {
    "document": [
      "Hanya dokumen dengan status terverifikasi yang dapat dibatalkan verifikasinya."
    ]
  }
}
```
* **Catatan:** Setelah revoke, workflow normal berlaku kembali — dokumen kembali masuk antrean `/api/documents/pending` dan dapat diverifikasi ulang via `PATCH /api/documents/{id}/verify`.

#### `GET /api/documents/{id}/view`
* **Deskripsi:** Menampilkan/streaming file dokumen secara inline di browser untuk tipe aman (PDF/JPEG/PNG); konten lain dipaksa sebagai attachment.
* **Akses:** Sama dengan aturan download:
  - Dokumen `terverifikasi`: semua role.
  - Dokumen belum terverifikasi: Manager (semua), Uploader (hanya miliknya sendiri), QC (hanya `menunggu verifikasi`), SBAP (tidak bisa).
* **Response:** Stream dengan `Content-Type` hasil deteksi magic bytes isi file tersimpan (PDF/PNG/JPEG); magic bytes tidak dikenali → `application/octet-stream` tanpa fallback ekstensi. `Content-Disposition: inline` hanya untuk PDF/JPEG/PNG yang aman; `application/octet-stream` selalu `attachment`; `X-Content-Type-Options: nosniff`; `Cache-Control: private, no-store`.

#### `GET /api/documents/{id}/download`
* **Deskripsi:** Mengunduh file dokumen asli.
* **Akses:** SBAP & Manager (hanya untuk dokumen berstatus `terverifikasi`), Uploader (hanya untuk dokumen miliknya).
* **Response:** Stream dengan `Content-Type` hasil deteksi magic bytes isi file tersimpan (PDF/PNG/JPEG; tidak dikenal → `application/octet-stream` tanpa fallback ekstensi), `Content-Disposition: attachment` dengan nama file yang disanitasi, `X-Content-Type-Options: nosniff`, dan `Cache-Control: private, no-store`.

#### `POST /api/documents/download-multiple`
* **Deskripsi:** Mengunduh beberapa dokumen terverifikasi sekaligus dalam 1 file arsip ZIP.
* **Akses:** SBAP & Manager
* **Request Body:** `{ "ids": [1, 2, 3] }` (1–50 ID, unik, bilangan bulat positif)
* **Batas resource:** total ukuran file maksimum 200 MB; jumlah ID di luar 1–50, duplikat, ID tidak valid, atau total ukuran melebihi batas → `422`.
* **Response:** Stream `application/zip`. File sementara dibersihkan setelah selesai maupun gagal, dan tidak dapat diakses publik.

#### `GET /api/documents/download-history`
* **Deskripsi:** Mengambil riwayat unduhan dokumen dari audit log (aksi `download_document`).
* **Akses:** Manager & SBAP. Manager melihat semua riwayat; SBAP hanya riwayat unduhannya sendiri. Role lain → `403`.
* **Query Params:** `search` (string maks. 255: nama file, NPM, prodi, atau deskripsi), `start_date`, `end_date` (`YYYY-MM-DD`, `end_date` harus ≥ `start_date`), `per_page` (default 20, di-cap 100), `page`; nilai tidak valid → `422`.
* **Response 200 OK:**
```json
{
  "message": "Riwayat unduhan berhasil diambil.",
  "data": [
    {
      "id": 88,
      "document_id": 12,
      "file_name": "Nilai_Struktur_Data.pdf",
      "npm": null,
      "prodi": "Teknik Informatika",
      "user_name": "Staf SBAP",
      "description": "Dokumen 'Nilai_Struktur_Data.pdf' diunduh.",
      "total_files": null,
      "downloaded_at": "2026-12-21T01:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 20,
    "total": 1
  }
}
```

#### `GET /api/documents/trashed`
* **Deskripsi:** Mengambil daftar dokumen yang berada di tempat sampah (*soft-deleted*).
* **Akses:** Manager only
* **Query Params:** `document_type`, `search`, `per_page`, `page`.
* **Response 200 OK:**
```json
{
  "message": "Daftar dokumen terhapus berhasil diambil.",
  "data": [
    {
      "id": 15,
      "file_name": "Nilai_Struktur_Data.pdf",
      "document_type": "nilai",
      "prodi": "Teknik Informatika",
      "deleted_at": "2026-08-21T02:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1
  }
}
```

#### `POST /api/documents/{id}/restore`
* **Deskripsi:** Memulihkan dokumen yang telah di-soft-delete kembali ke status aktif. `{id}` harus angka.
* **Akses:** Manager only
* **Response 409 Conflict:** sudah ada dokumen aktif dengan nama file yang sama:
```json
{
  "message": "Tidak dapat memulihkan dokumen karena sudah ada dokumen aktif dengan nama file 'nilai_pemweb_2024.pdf'."
}
```
* **Response 200 OK:**
```json
{
  "message": "Dokumen berhasil dipulihkan.",
  "data": {
    "id": 15,
    "file_name": "Nilai_Struktur_Data.pdf",
    "status": "Tidak Terverifikasi"
  }
}
```

#### `DELETE /api/documents/{id}/force-delete`
* **Deskripsi:** Menghapus data dokumen dari database dan menghapus file fisik PDF dari storage secara permanen.
* **Akses:** Manager only
* **Target:** Hanya dokumen yang sudah di-*soft-delete* (berada di tempat sampah, lihat `GET /api/documents/trashed`). Dokumen **aktif** tidak dapat di-force-delete — termasuk dokumen `terverifikasi`; untuk koreksi dokumen terverifikasi gunakan `POST /api/documents/{id}/revoke-verification`.
* **Response 200 OK:**
```json
{
  "message": "Dokumen berhasil dihapus permanen."
}
```
* **Response 404 Not Found:** Dokumen tidak ditemukan **atau** dokumen masih aktif (belum di-soft-delete):
```json
{
  "message": "Not Found."
}
```

---

### 4.7 Log Aktivitas / Audit Log (UC-03)

#### `GET /api/audit-logs`
* **Deskripsi:** Mengambil riwayat log seluruh aktivitas sistem (upload, update, delete, verify, reject, download, login).
* **Akses:** Manager only
* **Query Params:** `action` (string maks. 100), `user_id` (integer ≥ 1), `model_type` (string maks. 255), `start_date` & `end_date` (tanggal valid, keduanya diisi untuk filter rentang; `end_date` ≥ `start_date`), `search` (string maks. 255), `per_page` (default 20, di-cap 100), `page` (integer ≥ 1). Nilai tidak valid → `422`.
* **Response 200 OK:** Daftar audit logs + meta pagination.

#### `GET /api/audit-logs/statistics`
* **Deskripsi:** Statistik aktivitas total, aktivitas hari ini, breakdown tindakan, dan recent activities.
* **Akses:** Manager only
* **Query Params:** `start_date`, `end_date` (opsional, tanggal valid; `end_date` ≥ `start_date`; default 30 hari terakhir). Nilai tidak valid → `422`.

#### `GET /api/audit-logs/export`
* **Deskripsi:** Mengekspor riwayat log audit ke file CSV.
* **Akses:** Manager only
* **Query Params:** `format` (opsional, hanya `csv`; nilai lain → `422`), `action` (maks. 100), `user_id` (integer ≥ 1), `start_date`, `end_date` (tanggal valid, `end_date` ≥ `start_date`; default 30 hari terakhir). Nilai tidak valid → `422`.
* **Sanitasi CSV:** Nilai sel yang diawali `=`, `+`, `-`, `@`, tab, CR, atau LF (atau spasi diikuti karakter formula) diberi awalan apostrof (`'`) saat ekspor untuk mencegah formula injection; data asli di database tidak diubah.

---

### 4.8 Laporan & Analitik Performa QC (UC-09, UC-16)

#### `GET /api/reports/dashboard`
* **Deskripsi:** Ringkasan statistik laporan dan aktivitas dokumen untuk widget dashboard manajerial.
* **Akses:** Manager only
* **Query Params:** `start_date`, `end_date` (opsional, tanggal valid; `end_date` ≥ `start_date`; default awal bulan–sekarang). Nilai tidak valid → `422`.

#### `POST /api/reports/generate`
* **Deskripsi:** Menghasilkan dokumen laporan resmi dalam format PDF atau Excel (XLSX/CSV).
* **Akses:** Manager only
* **Request Body:**
```json
{
  "type": "monthly",
  "period_start": "2026-08-01",
  "period_end": "2026-08-31",
  "format": "pdf",
  "style": "detailed",
  "content": ["upload_stats", "qc_metrics", "doc_status", "user_activity"]
}
```
* **Validasi:** `type` ∈ `monthly`/`annual`/`custom`; `format` ∈ `pdf`/`xlsx`/`csv`; `style` ∈ `detailed`/`summary`/`executive` (opsional); `content[]` ∈ `upload_stats`/`qc_metrics`/`doc_status`/`user_activity`/`trend_analysis`; `period_end` ≥ `period_start`. Nilai tidak valid → `422`.
* **Response:** File stream PDF (`application/pdf`), Excel (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`), atau CSV (`text/csv`; sel disanitasi formula injection seperti ekspor audit log).
* **Response 500:** `{ "message": "Gagal membuat laporan. Silakan coba lagi." }` — detail error hanya dicatat di log server (diredaksi).

#### `GET /api/reports/qc-performance` (UC-16)
* **Deskripsi:** Analitik performa individual staf verifikator QC, volume verifikasi/penolakan, tingkat akurasi verifikasi, serta status keaktifan online staf.
* **Akses:** Manager only
* **Query Params:** `start_date`, `end_date` (tanggal valid; `end_date` ≥ `start_date`; default awal tahun–sekarang), `per_page` (default 10, di-cap 100), `page` (integer ≥ 1). Nilai tidak valid → `422`.
* **Response 200 OK:**
```json
{
  "summary": {
    "total_qc_staff": 4,
    "active_online_qc": 2,
    "total_verified": 190,
    "total_rejected": 15,
    "average_accuracy_rate": 92.68
  },
  "verifiers": [
    {
      "id": 3,
      "name": "Staf QC 1",
      "email": "qc1@test.com",
      "is_online": true,
      "last_seen_at": "2026-08-21T01:20:00.000000Z",
      "total_processed": 110,
      "verified_count": 102,
      "rejected_count": 8,
      "accuracy_rate": 92.73
    }
  ],
  "pagination": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 10,
    "total": 4
  },
  "period": {
    "start_date": "2026-01-01",
    "end_date": "2026-08-21"
  }
}
```

---

### 4.9 Backup & Verifikasi Restore (Manager)

Semua endpoint backup hanya dapat diakses role **Manager**; role lain → `403 Forbidden`. Semua endpoint memerlukan sesi aktif (`401` bila belum login).

#### `GET /api/backups`
* **Deskripsi:** Mengambil riwayat backup database/arsip beserta konfigurasi backup aktif.
* **Query Params:** `per_page` (default 20, di-cap 100), `page` (integer ≥ 1); nilai tidak valid → `422`.
* **Response 200 OK:**
```json
{
  "message": "Riwayat backup berhasil diambil.",
  "data": [
    {
      "id": 12,
      "filename": "backup_2026-12-21_020000.sql.gz",
      "disk": "r2_backup",
      "status": "completed",
      "size_bytes": 1048576,
      "size_for_humans": "1 MB",
      "checksum": "a1b2c3d4e5f6",
      "file_count": 120,
      "files_skipped": 3,
      "has_config_backup": true,
      "metadata": { "tables": 24 },
      "error_message": null,
      "finished_at": "2026-12-21T02:00:45.000000Z",
      "duration_seconds": 45,
      "triggered_by": { "id": 1, "name": "Manager User" },
      "created_at": "2026-12-21T02:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 20,
    "total": 1
  },
  "settings": {
    "retention_days": 14,
    "schedule_at": "02:00",
    "disk": "r2_backup",
    "disk_configured": true,
    "fallback_mode": false,
    "backup_bucket": "arsip-backup",
    "include_files": true,
    "include_env": true
  }
}
```

#### `POST /api/backups`
* **Deskripsi:** Menjalankan backup database/arsip secara sinkron. `status` backup: `running`, `completed`, `failed`.
* **Request Body:** tidak ada.
* **Response 201 Created:**
```json
{
  "message": "Backup berhasil dibuat.",
  "data": {
    "id": 12,
    "filename": "backup_2026-12-21_020000.sql.gz",
    "disk": "r2_backup",
    "status": "completed",
    "size_bytes": 1048576,
    "size_for_humans": "1 MB",
    "checksum": "a1b2c3d4e5f6",
    "file_count": 120,
    "files_skipped": 3,
    "has_config_backup": true,
    "metadata": { "tables": 24 },
    "error_message": null,
    "finished_at": "2026-12-21T02:00:45.000000Z",
    "duration_seconds": 45,
    "triggered_by": { "id": 1, "name": "Manager User" },
    "created_at": "2026-12-21T02:00:00.000000Z"
  }
}
```
* **Response 409 Conflict:** backup lain sedang berjalan.
```json
{
  "message": "Backup lain sedang berjalan. Tunggu hingga selesai."
}
```
* **Response 500:** `{ "message": "Backup gagal dijalankan: terjadi kesalahan internal. Periksa log server." }` — pesan error internal disanitasi; detail hanya di log server.

#### `POST /api/backups/verify`
* **Deskripsi:** Menjalankan verifikasi restore untuk backup sukses terbaru atau `backup_id` tertentu. Hasil selalu disimpan. Kegagalan verifikasi tetap mengembalikan `200` dengan `data.status = failed` dan pesan penyebab.
* **Request Body (opsional):**
```json
{
  "backup_id": 12
}
```
* **Response 200 OK (verifikasi lulus):**
```json
{
  "message": "Backup berhasil diverifikasi.",
  "data": {
    "id": 7,
    "status": "passed",
    "message": "Verifikasi restore berhasil.",
    "row_counts": { "documents": 240, "users": 18 },
    "duration_seconds": 12.5,
    "backup": { "id": 12, "filename": "backup_2026-12-21_020000.sql.gz", "finished_at": "2026-12-21T02:00:45.000000Z" },
    "triggered_by": { "id": 1, "name": "Manager User" },
    "created_at": "2026-12-21T02:01:00.000000Z"
  }
}
```
* **Response 200 OK (verifikasi gagal):** `message` berisi `"Verifikasi backup gagal: <penyebab>"`, `data.status = failed`.
* **Response 422:** `{ "message": "Belum ada backup sukses untuk diverifikasi." }` atau backup dengan ID yang diminta tidak ditemukan.

#### `GET /api/backups/verifications/latest`
* **Deskripsi:** Mengambil hasil verifikasi restore terakhir.
* **Response 200 OK:** struktur sama dengan `POST /api/backups/verify`. Bila belum ada verifikasi, `data` bernilai `null` dan `message` = `"Belum ada verifikasi backup."`.

#### `GET /api/backups/{id}/download`
* **Deskripsi:** Mengunduh file dump database backup sebagai arsip `.sql.gz`. Aksi dicatat di audit log.
* **Response 200 OK:** stream file biner (`application/gzip`, nama file `<filename>.sql.gz`).
* **Response 404:** backup atau file backup tidak ditemukan di penyimpanan.

---

## 5. Status Code & Penanganan Error

| HTTP Status Code | Makna & Penggunaan | Contoh Kasus |
| :--- | :--- | :--- |
| **`200 OK`** | Permintaan berhasil diproses. | Mengambil list data, update sukses, preview file. |
| **`201 Created`** | Resource baru berhasil dibuat. | Upload dokumen, buat user baru, tambah prodi baru. |
| **`400 Bad Request`** | Parameter request salah / tidak valid. | Permintaan tidak memenuhi logika prasyarat. |
| **`401 Unauthenticated`** | Sesi belum login atau cookie tidak valid. | Belum login atau session expired. |
| **`403 Forbidden`** | Pengguna login tetapi tidak punya hak akses. | Uploader mencoba akses halaman manajemen user manager. |
| **`404 Not Found`** | Data ID atau route tidak ditemukan. | ID Dokumen tidak ada di database; Swagger di production. |
| **`409 Conflict`** | Konflik dengan data/Proses yang sedang berjalan. | Nama file dokumen sudah dipakai; backup lain sedang berjalan; restore bentrok nama file. |
| **`422 Unprocessable Entity`** | Validasi form request/query gagal atau aturan bisnis dilanggar. | Format email salah, parameter query tidak valid, key system setting tidak ada, file bukan PDF, ukuran melebihi batas. |
| **`429 Too Many Requests`** | Melebihi batas rate limit atau akun terkunci. | 75 login/menit terlampaui; sso-login > 10/menit; akun terkunci 5 menit (Manager) / 1 menit (role lain); check-email > 10/menit; csrf-token > 30/menit. |
| **`500 Server Error`** | Terjadi kendala internal server / database. | Error eksepsi storage / koneksi DB terputus; pesan ke klien disanitasi, detail hanya di log server. |
| **`502 Bad Gateway`** | Respons dari layanan pihak ketiga tidak valid. | `POST /api/auth/sso-login`: respons SSO kampus tidak berisi identitas user / bukan JSON. |
| **`503 Service Unavailable`** | Layanan pendukung belum dikonfigurasi atau tidak dapat dihubungi. | `POST /api/auth/sso-login`: `CAMPUS_SSO_API_KEY` kosong, API key ditolak endpoint SSO kampus, atau endpoint SSO kampus timeout/error. |

---

## 6. Aturan Keamanan Lintas Endpoint (Batch 1–6 Phase 7)

Aturan berikut berlaku untuk seluruh endpoint di atas dan merupakan hasil remediasi keamanan Phase 7 Batch 1–6.

### A. Otorisasi dan Visibilitas Data
- Semua endpoint selain `POST /api/auth/login`, `POST /api/auth/sso-login`, `POST /api/auth/check-email`, `GET /api/auth/csrf-token`, dan `GET /sanctum/csrf-cookie` wajib sesi Sanctum aktif; policy/otorisasi diperiksa di server (frontend bukan batas keamanan).
- `POST /api/auth/sso-login`: `CAMPUS_SSO_API_KEY` hanya dipakai di sisi server dan tidak pernah diekspos ke klien; password dan API key tidak ditulis ke log. Login SSO hanya membuat sesi untuk user lokal yang cocok, atau membuat user baru hanya bila `CAMPUS_SSO_AUTO_CREATE=true`.
- **Uploader** hanya dapat melihat detail dan metadata dokumen miliknya sendiri; dokumen milik user lain → `403`.
- **SBAP** hanya dapat melihat metadata/daftar dan mengunduh dokumen berstatus `terverifikasi`; filter `status` dari request diabaikan untuk SBAP; statistik dokumen → `403`.
- **Manager** satu-satunya role untuk manajemen user, system settings, backup/verifikasi restore, audit log, laporan, trash/restore/force-delete, dan revoke verification.
- Manajer tidak dapat menghapus akun sendiri; user yang masih memiliki dokumen tidak dapat dihapus (`422`).
- `GET /api/documents/download-history`: Manager melihat semua, SBAP hanya miliknya sendiri, role lain `403`.

### B. Validasi Input
- Form request dan query parameter divalidasi ketat (tipe, panjang, enum, tanggal, rentang `end_date` ≥ `start_date`). Nilai tidak valid → `422`.
- `per_page` minimal `1` dan nilai di atas `100` di-cap ke `100`; `page` minimal `1`.
- Bulk action (`delete-multiple`, `download-multiple`, hapus user) menerima `ids` 1–50 item, integer positif, unik, dan harus ada di database; pelanggaran → `422`.
- Total ukuran `POST /api/documents/download-multiple` maksimal 200 MB; melebihi batas → `422`.
- `PUT /api/system-settings` memberlakukan aturan per key: `max_upload_size_mb` 1–100, `allowed_file_types` token dipisah koma hanya `pdf`/`jpg`/`jpeg`/`png` tanpa duplikat/kosong, `app_name` 1–100 karakter, `notification_email_enabled` `true`/`false`/`1`/`0`, `value` maks. 500 karakter, key wajib ada di tabel `system_settings`.
- `PATCH /api/documents/{id}/verify`: `status` hanya `terverifikasi` atau `tidak terverifikasi`; alasan penolakan (`verification_note`) wajib diisi dan tidak boleh kosong/hanya spasi, maks. 500 karakter.

### C. Upload, Penyimpanan, dan Output File
- Upload menolak nama file yang sudah dipakai dokumen aktif lain (`409`, case-insensitive dan trim); restore menolak bila ada dokumen aktif dengan nama file sama (`409`).
- Tipe MIME file `download`/`view` ditentukan dari magic bytes isi file, bukan ekstensi. Hanya PDF/PNG/JPEG yang boleh `inline`; selain itu `attachment` dengan `application/octet-stream`.
- Respons file memakai `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, dan nama file yang disanitasi.
- ZIP bulk download memakai nama acak, batas 200 MB, dan file sementara selalu dibersihkan setelah selesai atau gagal.
- Ekspor CSV (audit log dan laporan) menetralisasi sel yang berpotensi menjadi formula spreadsheet dengan awalan apostrof (`'`).

### D. Error, Log, dan Konfigurasi Operasional
- Format error JSON seragam untuk route `api/*` (`401`, `403`, `404`, `409`, `422`, `429`, `500`).
- Pesan internal (SQLSTATE, path server, host/credential, stack trace) tidak pernah dikirim ke klien; `PublicErrorMessage` menggantinya dengan pesan umum. Detail teknis dicatat di log server dan diredaksi (`RedactSensitiveData`: password, token, cookie, session, secret).
- Swagger UI dan spec (`/api/documentation`, `/api/docs`, asset) hanya aktif di non-production; di production mengembalikan `404`.
- Production memakai cookie sesi `Secure`, `SameSite=None`, `HttpOnly`, origin terbatas lewat `SANCTUM_STATEFUL_DOMAINS` dan `CORS_ALLOWED_ORIGINS`, serta header keamanan pada semua respons API.
- Rate limit: login 75/menit per IP, sso-login 10/menit per IP, check-email 10/menit, csrf-token 30/menit; lockout akun setelah 5 percobaan gagal (Manager 5 menit, role lain 1 menit). Nilai login dapat diatur lewat env `LOGIN_*`; konfigurasi SSO lewat env `CAMPUS_SSO_*`.
