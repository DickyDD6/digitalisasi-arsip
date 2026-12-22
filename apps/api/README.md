# Sistem Digitalisasi Arsip - API Backend

## 📋 Overview

RESTful API untuk sistem digitalisasi arsip dengan fitur:

- **Authentication:** Laravel Sanctum Session-Based (Stateful SPA Auth)
- **Authorization:** Role-based access control (Manager, QC, Uploader, SBAP)
- **Security:** Dual-layer rate limiting, account lockout, comprehensive audit logging
- **Performance:** Optimized database queries, efficient indexes

---

## 🚀 Quick Start

### Prerequisites

- PHP 8.5+ (teruji kompatibel pada PHP 8.5.8)
- Composer 2.x
- MySQL 8.0+ / MariaDB
- Node.js (untuk frontend)

### Installation

```bash
# 1. Clone repository
git clone <repository-url>
cd apps/api

# 2. Install dependencies
composer install

# 3. Setup environment
cp .env.example .env
php artisan key:generate

# 4. Configure database (.env)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=digitalisasi_arsip
DB_USERNAME=root
DB_PASSWORD=

# 5. Run migrations & seeders
php artisan migrate
php artisan db:seed

# 6. Start server
php artisan serve
```

Server running at: `http://localhost:8000`

---

## 📚 Documentation

| Document | Description |
| --- | --- |
| [API_CONTRACT.md](API_CONTRACT.md) | Official API Contract Specification (v4.0.0) |
| [Panduan_Testing_API_Postman.md](Panduan_Testing_API_Postman.md) | Comprehensive API testing guide |
| [Swagger UI (`/api/documentation`)](http://localhost:8000/api/documentation) | Interactive OpenAPI 3.0 Documentation |
| [docs/security-testing-guide.md](docs/security-testing-guide.md) | Security features testing guide |
| [docs/sanctum-integration.md](docs/sanctum-integration.md) | Integrasi frontend (Sanctum session + CSRF) |
| [docs/operational-security-guide.md](docs/operational-security-guide.md) | Prosedur keamanan operasional dan verifikasi manual |
| [docs/backup-restore-guide.md](docs/backup-restore-guide.md) | Backup, restore, dan verifikasi scheduler |

---

## 🔐 Authentication

API menggunakan **Laravel Sanctum Session-Based Authentication (Stateful)**:

```
1. GET /sanctum/csrf-cookie → Set CSRF Cookie
2. POST /api/auth/login → Authenticate & Regenerate Session Cookie
3. Request berikutnya menyertakan Cookie & Header X-XSRF-TOKEN
```

Alternatif login: `POST /api/auth/sso-login` dengan `{ "username", "password" }` akun SSO kampus. Backend memanggil endpoint SSO kampus memakai header `X-API-Key` (env `CAMPUS_SSO_API_KEY`), lalu membuat sesi cookie yang sama.

### Session Management

- **Login:** Autentikasi kredensial & `session()->regenerate()`
- **Login SSO:** User lokal dicocokkan lewat email (lalu NIP); `CAMPUS_SSO_AUTO_CREATE=true` membuat user baru dengan role `CAMPUS_SSO_DEFAULT_ROLE`
- **Logout:** Invalidasi session via `Auth::guard('web')->logout()` & `session()->invalidate()`

---

## 🔐 Security Features

### Dual-Layer Rate Limiting

- **Layer 1 (IP-based):** 75 login attempts/minute per IP
- **Layer 2 (Account-based):** 5 failed attempts → temporary lockout
    - Manager: Locked for 5 minutes
    - Other roles: Locked for 1 minute

### Audit Logging

All critical actions logged:

- User management
- Document operations (upload, verify, download, delete)
- Authentication events (login, logout, lockout)

### Configuration

Rate limiting configurable via `.env`:

```env
LOGIN_IP_LIMIT_ATTEMPTS=75
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_MANAGER_MINUTES=5
LOGIN_LOCKOUT_DEFAULT_MINUTES=1
```

See `config/login-security.php` for all options.

---

## 📊 API Endpoints

### Public Endpoints

- `GET /sanctum/csrf-cookie` - Initialize CSRF protection
- `GET /api/auth/csrf-token` - CSRF token JSON untuk dashboard cross-origin
- `POST /api/auth/login` - Login (rate limited)
- `POST /api/auth/sso-login` - Login SSO kampus (butuh `CAMPUS_SSO_API_KEY`; throttle 10/menit + lockout)
- `POST /api/auth/check-email` - Check email availability

### Protected Endpoints (auth:sanctum — Stateful Session required)

**Authentication:**

- `GET /api/auth/me` - Current user
- `POST /api/auth/logout` - Logout (invalidate session)

**Users (Manager only):**

- `GET /api/users` - List users
- `POST /api/users` - Create user
- `GET /api/users/{id}` - View user
- `PATCH /api/users/{id}` - Update user
- `DELETE /api/users/{id}` - Delete user
- `GET /api/users/statistics` - User statistics
- `POST /api/users/delete-multiple` - Delete multiple users

**Documents:**

- `GET /api/documents` - List documents
- `POST /api/documents` - Upload document (Uploader/Manager)
- `GET /api/documents/{id}` - View document
- `PATCH /api/documents/{id}` - Update document (Uploader/Manager)
- `DELETE /api/documents/{id}` - Delete document (Uploader/Manager)
- `GET /api/documents/pending` - Pending documents (QC/Manager)
- `PATCH /api/documents/{id}/verify` - Verify/reject (QC/Manager)
- `GET /api/documents/{id}/download` - Download document
- `GET /api/documents/{id}/view` - View document inline (PDF viewer)
- `POST /api/documents/download-multiple` - Download multiple as ZIP
- `POST /api/documents/delete-multiple` - Delete multiple documents
- `GET /api/documents/statistics` - Document statistics

**Notifications:**

- `GET /api/notifications` - List user notifications (`?unread_only=true`)
- `GET /api/notifications/unread-count` - Get unread count badge
- `PATCH /api/notifications/{id}/read` - Mark single notification as read
- `POST /api/notifications/mark-all-read` - Mark all user notifications as read
- `DELETE /api/notifications/{id}` - Delete notification

**System Settings:**

- `GET /api/system-settings` - List system settings (`?group=general`)
- `PUT /api/system-settings` - Bulk update system settings (Manager only)

**Master Data:**

- `GET /api/prodis` - List active FT Unpas Prodis
- `POST /api/prodis` - Create new Prodi (Manager only)
- `GET /api/document-types` - List document types

**Audit Logs (Manager only):**

- `GET /api/audit-logs` - List audit logs
- `GET /api/audit-logs/statistics` - Statistics
- `GET /api/audit-logs/export` - Export to CSV

**Reports (Manager only):**

- `POST /api/reports/generate` - Generate report (PDF/Excel/CSV)
- `GET /api/reports/dashboard` - Dashboard statistics
- `GET /api/reports/qc-performance` - QC Verifier Performance report & online status

---

## 👥 User Roles

| Role         | Permissions                                                       |
| ------------ | ----------------------------------------------------------------- |
| **Manager**  | Full access (user management, all documents, audit logs, reports) |
| **QC**       | Verify/reject documents, view & download pending documents        |
| **Uploader** | Upload, update, delete own documents                              |
| **SBAP**     | Download & view verified documents                                |

---

## 🗄️ Database Schema

### Core Tables

- `users` - User accounts with roles & `last_seen_at` timestamp
- `documents` - Document metadata & file info
- `notifications` - System notifications triggered on document verification
- `system_settings` - Centralized application configurations
- `prodis` - Master Data Program Studi FT Unpas
- `document_types` - Master Data Jenis Dokumen
- `audit_logs` - Comprehensive activity logging
- `login_attempts` - Failed login tracking
- `personal_access_tokens` - Sanctum token table (tersedia; tidak dipakai alur auth session/cookie saat ini)

### Document Types (Enum & Master Data)

- `nilai` - Nilai/Grades
- `ijazah` - Diploma/Certificate
- `transkrip` - Transcript
- `berita_acara_sidang` - Sidang Report

### Prodi (Program Studi - Enum & Master Data)

- Informatika (TIF), Pangan (TP), Industri (TI), Mesin (TMI), Lingkungan (TL), Perencanaan Wilayah Kota (PWK)

---

## 🧪 Testing

### Run Tests

```bash
php artisan test

# With increased memory (if needed)
php -d memory_limit=2G artisan test
```

### Test Coverage

- Pest test suite backend (lihat hasil CI/laporan Phase 7; jumlah test dapat berubah)
- Authentication & authorization
- Notifications API & automated event triggers
- System settings & Master data API
- QC performance reports & user activity tracking
- CRUD operations
- Security features (rate limiting, lockout)
- Audit logging
- Report generation

---

## 🔄 Versions

| Version  | Released   | Features                                                   |
| -------- | ---------- | ---------------------------------------------------------- |
| **v4.2** | 2026-12-21 | Login SSO kampus (`POST /api/auth/sso-login`, env `CAMPUS_SSO_*`) |
| **v4.1** | 2026-12-20 | Remediasi keamanan Phase 7: hardening operasional, logging, MySQL TLS config, dokumentasi session-based |
| **v4.0** | 2026-07-28 | Master Backend Revision API: Notifications, Settings, Master Data (Prodi & DocumentTypes), QC Performance Report, Automatic Event Triggers |
| **v3.1** | 2026-07-21 | PHP 8.5.8 compatibility upgrade & Composer dependency update |
| **v3.0** | 2026-07-18 | Session-based Sanctum authentication (Stateful SPA auth)   |
| **v2.2** | 2026-01-28 | Rate limiting, account lockout, enhanced audit logging     |
| **v2.1** | 2025-12-15 | Enum support, berita_acara_sidang document type            |
| **v2.0** | 2025-11-20 | Sanctum stateful API, optimized responses                  |
| **v1.0** | 2025-10-01 | Initial release                                            |

---

## 🛠️ Tech Stack

**Backend:**

- Laravel 12.x
- PHP 8.5+ (8.5.8)
- MySQL 8.0+

**Authentication:**

- Laravel Sanctum (Session-Based / Stateful SPA)
- Cookie-based authentication with CSRF protection

**Security:**

- Rate limiting (IP + Account)
- Role-based access control
- Comprehensive audit logging
- SQL injection prevention (Eloquent ORM)
- XSS protection

---

## 📝 Environment Variables

Daftar lengkap ada di `.env.example`. File itu adalah template lokal, **bukan**
konfigurasi production. Nilai production diisi lewat secret store/dashboard Render.

### Required (contoh production)

```env
APP_NAME="Digitalisasi Arsip API"
APP_ENV=production
APP_KEY=<generated di secret store>
APP_DEBUG=false
APP_URL=https://api.example.com

LOG_CHANNEL=stderr
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=<host-database>
DB_PORT=3306
DB_DATABASE=digitalisasi_arsip
DB_USERNAME=<user-aplikasi-least-privilege>
DB_PASSWORD=<secret>
# MYSQL_ATTR_SSL_CA=<path-ca> ; MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=none
SESSION_DOMAIN=.example.com
SANCTUM_STATEFUL_DOMAINS=dashboard.example.com
CORS_ALLOWED_ORIGINS=https://dashboard.example.com

FILESYSTEM_DISK=r2
R2_ACCESS_KEY_ID=<secret>
R2_SECRET_ACCESS_KEY=<secret>
R2_BUCKET=<bucket-dokumen>
R2_ENDPOINT=<endpoint-r2>
R2_REGION=auto
R2_BACKUP_BUCKET=<bucket-backup-terpisah>
R2_BACKUP_ENDPOINT=<endpoint-r2>
R2_BACKUP_ACCESS_KEY_ID=<secret-terpisah>
R2_BACKUP_SECRET_ACCESS_KEY=<secret-terpisah>
BACKUP_ARCHIVE_PASSWORD=<secret>
```

### Optional (Rate Limiting)

```env
LOGIN_IP_LIMIT_ATTEMPTS=75
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_MANAGER_MINUTES=5
LOGIN_LOCKOUT_DEFAULT_MINUTES=1
LOGIN_CLEANUP_AFTER_MINUTES=10
```

### SSO Kampus (`CAMPUS_SSO_*`)

Login SSO aktif bila `CAMPUS_SSO_API_KEY` diisi. Variabel lain opsional dan memakai default:

```env
CAMPUS_SSO_URL=https://unpas.dev/api/sso/login
CAMPUS_SSO_API_KEY=<secret-dari-kampus>
CAMPUS_SSO_TIMEOUT=10
CAMPUS_SSO_USERNAME_FIELD=username
CAMPUS_SSO_PASSWORD_FIELD=password
CAMPUS_SSO_AUTO_CREATE=false
CAMPUS_SSO_DEFAULT_ROLE=uploader
```

- `CAMPUS_SSO_API_KEY`: wajib; dikirim ke endpoint SSO lewat header `X-API-Key`. Bila kosong atau ditolak endpoint SSO, `POST /api/auth/sso-login` mengembalikan `503`.
- `CAMPUS_SSO_AUTO_CREATE=false`: akun kampus harus sudah terdaftar di tabel `users` (email/NIP sama). `true`: user lokal dibuat otomatis dengan role `CAMPUS_SSO_DEFAULT_ROLE` (`manager`/`uploader`/`qc`/`sbap`).
- `CAMPUS_SSO_USERNAME_FIELD` / `CAMPUS_SSO_PASSWORD_FIELD`: nama field body yang dikirim ke SSO kampus, ubah bila endpoint kampus memakai nama lain (mis. `email`).
- Password kampus dan API key tidak pernah disimpan atau ditulis ke log.

---

## 🚀 Deployment

### Production Checklist

- [ ] Set `APP_ENV=production` dan `APP_DEBUG=false`
- [ ] Set `APP_KEY`, `APP_URL`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE`
- [ ] Configure `CORS_ALLOWED_ORIGINS` dan `SANCTUM_STATEFUL_DOMAINS`
- [ ] Set `LOG_CHANNEL=stderr` dan `LOG_LEVEL=warning` (atau centralized logging)
- [ ] Siapkan secret store: `R2_*`, `R2_BACKUP_*` (bucket/kredensial terpisah), `BACKUP_ARCHIVE_PASSWORD`, `CAMPUS_SSO_API_KEY` (bila login SSO dipakai)
- [ ] Verifikasi MySQL TLS (`MYSQL_ATTR_SSL_CA`, verifikasi sertifikat) dan `SHOW GRANTS` user aplikasi
- [ ] Run migrations: `php artisan migrate --force`
- [ ] Clear caches:
    ```bash
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    ```
- [ ] Set up SSL/HTTPS dan verifikasi header/TLS di edge
- [ ] Verifikasi backup dan restore — lihat [`docs/backup-restore-guide.md`](docs/backup-restore-guide.md)
- [ ] Pastikan scheduler berjalan (Render Cron Job/cron eksternal): `php artisan schedule:run` tiap menit; jangan aktifkan scheduler container ganda
- [ ] Tidak menggunakan `MAIL_MAILER=log` di production
- [ ] Monitoring eksternal/uptime alert dan review audit log — lihat [`docs/operational-security-guide.md`](docs/operational-security-guide.md)

Catatan: dokumen ini tidak menyatakan production sudah siap. Status verifikasi
manual production ada di `docs/operational-security-guide.md` dan laporan Phase 7.

---

## 📞 Support

For questions or issues:

- Review documentation in `docs/` directory
- Check the Swagger UI at `/api/documentation` (spec: `storage/api-docs/api-docs.json`) for the API specification
- Review audit logs for debugging

---

## ✅ Status

**Belum dinyatakan Production Ready.**

- Implementasi memakai Laravel Sanctum session-based (cookie + CSRF), bukan Bearer Token/stateless.
- Remediasi keamanan Phase 7 Batch 0–6 telah diterapkan di repository; verifikasi manual production (Render, R2, MySQL, GitHub, monitoring, akses) masih diperlukan.
- Lihat `docs/operational-security-guide.md` untuk prosedur dan checklist verifikasi manual.

**Last Updated:** 2026-12-21
