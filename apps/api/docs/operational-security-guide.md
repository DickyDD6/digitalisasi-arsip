# Panduan Keamanan Operasional

Versi dokumen: 1.0 (20 Desember 2026)
Ruang lingkup: prosedur operasional untuk Render, GitHub, Cloudflare R2, MySQL,
GitHub Actions, dan akses aplikasi Digitalisasi Arsip.

> **Status penting:** Dokumen ini adalah prosedur yang harus dijalankan operator.
> Keberadaan dokumen tidak membuktikan MFA, review akses, monitoring eksternal,
> rotasi credential, atau backup terjadwal sudah aktif di production. Semua item
> berstatus **NEEDS MANUAL VERIFICATION** sampai ada bukti dari dashboard/log.

---

## 1. Prinsip umum

- Gunakan akun individual, bukan akun bersama.
- Terapkan least privilege: beri izin minimum yang dibutuhkan per peran.
- Pisahkan akses administrator production dari akses developer.
- Simpan secret hanya di secret store (Render/GitHub/Cloudflare), bukan di Git.
- Jangan menyalin `.env.example` sebagai konfigurasi production.
- Catat setiap perubahan akses, rotasi secret, dan insiden.

---

## 2. Pengelolaan akses administrator dan least privilege

1. Inventarisasi pemilik akses production: Render (workspace/service/database),
   GitHub (repository/branch protection/environments), Cloudflare (R2/account),
   dan MySQL (user database).
2. Tetapkan peran minimum:
   - Developer: akses baca/tulis repository dan environment staging; tanpa akses
     produksi atau secret production.
   - Operator/Admin production: akses dashboard production; MFA wajib.
   - DBA: akses database terbatas sesuai tugas.
3. Review daftar anggota dan peran minimal setiap 3 bulan.
4. Jangan memakai akun pribadi bersama; setiap perubahan production harus dapat
   ditelusuri ke individu.
5. Verifikasi di dashboard apakah MFA/2FA aktif untuk setiap layanan. Jangan
   menyatakan MFA aktif sebelum ada bukti.

---

## 3. Pengelolaan credential dan rotasi secret

Secret yang perlu dikelola: `APP_KEY`, `DB_PASSWORD`, `R2_ACCESS_KEY_ID`,
`R2_SECRET_ACCESS_KEY`, `R2_BACKUP_*`, `BACKUP_ARCHIVE_PASSWORD`, serta secret
GitHub/Render bila ada.

Prosedur rotasi:

1. Buat credential baru di layanan terkait (Render env, Cloudflare R2 token,
   database user).
2. Perbarui nilai di secret store/dashboard Render. Jangan commit ke Git.
3. Untuk `APP_KEY`: gunakan `APP_PREVIOUS_KEYS` sementara bila perlu mendekripsi
   data lama, lalu hapus setelah migrasi selesai. Catat dampaknya pada session
   dan data terenkripsi.
4. Deploy ulang service dan verifikasi `/up`, login, upload/download, dan backup.
5. Cabut credential lama setelah verifikasi berhasil.
6. Catat tanggal rotasi, pelaksana, dan alasan.

Jadwal: rotasi segera setelah ada indikasi kebocoran atau pergantian operator;
rotasi berkala sesuai kebijakan institusi (belum ditetapkan, lihat BD-04/BD-05).

---

## 4. Akses GitHub dan deployment

1. Wajib MFA untuk semua anggota organisasi.
2. Batasi hak admin repository; gunakan branch protection pada `main` dan `dev`
   dengan required checks CI (audit, typecheck, build, Pest).
3. Pin GitHub Actions ke commit SHA (sudah dilakukan di Batch 5). Perbarui pin
   secara berkala setelah review.
4. GITHUB_TOKEN dibatasi `permissions: contents: read` di workflow.
5. Verifikasi apakah auto-deploy Render aktif. Bila aktif, pertimbangkan
   menonaktifkannya atau menghubungkannya dengan gate CI dan approval production.
6. Jangan menyimpan secret production di variabel repository yang terbuka ke
   pull request dari fork.

---

## 5. Akses Cloudflare R2 dan pemisahan bucket

1. Pastikan bucket dokumen (`R2_BUCKET`) dan bucket backup (`R2_BACKUP_BUCKET`)
   adalah bucket fisik yang berbeda.
2. Buat token R2 terpisah untuk aplikasi dan backup, dengan izin minimum:
   aplikasi hanya bucket dokumen; backup hanya bucket backup.
3. Isi `R2_BACKUP_BUCKET`, `R2_BACKUP_ENDPOINT`, `R2_BACKUP_ACCESS_KEY_ID`,
   `R2_BACKUP_SECRET_ACCESS_KEY` agar tidak fallback ke kredensial utama.
4. Nonaktifkan public access/custom domain untuk bucket arsip. Verifikasi CORS,
   lifecycle, versioning, dan object lock sesuai kebutuhan retensi.
5. Jangan pernah menaruh credential R2 di kode, issue, atau log.

---

## 6. Database security dan MySQL TLS

1. Verifikasi user aplikasi dengan `SHOW GRANTS FOR '<user>'@'<host>';`.
   User aplikasi sebaiknya hanya memiliki hak DML (`SELECT`, `INSERT`, `UPDATE`,
   `DELETE`) pada schema aplikasi. Hindari `SUPER`, `GRANT OPTION`, `CREATE USER`,
   atau hak lintas database.
2. Dokumentasikan kebutuhan privilege untuk `backup:verify`, yang membuat database
   sementara `arsip_verify_*`. Bila memungkinkan, gunakan user verifikasi terpisah
   atau jalankan verifikasi di staging. Jangan memberi `CREATE`/`DROP DATABASE`
   ke user aplikasi hanya demi kenyamanan tanpa persetujuan DBA.
3. Verifikasi apakah koneksi production memakai TLS:
   - Periksa setting jaringan database di dashboard Render (akses publik/privat).
   - Aktifkan TLS dengan CA server: isi `MYSQL_ATTR_SSL_CA` (path sertifikat CA)
     dan pastikan `MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true`.
   - Jalankan `SHOW SESSION STATUS LIKE 'Ssl_cipher';` pada sesi aplikasi/staging
     untuk memastikan cipher tidak kosong.
4. Jangan menonaktifkan verifikasi sertifikat hanya agar koneksi berhasil. Bila CA
   belum tersedia, koordinasikan dengan administrator database.
5. Rotasi password database melalui dashboard dan secret store; jangan menaruh
   password di dokumen atau tiket publik.

Status production: **NEEDS MANUAL VERIFICATION** (TLS, akses jaringan, dan grants
tidak dapat dibuktikan dari repository).

---

## 7. Prosedur kegagalan backup

1. Gunakan `php artisan backup:health` dan halaman **Sistem & Backup** untuk melihat
   status backup terakhir.
2. Bila backup gagal, periksa notifikasi in-app Manager dan log server
   (`storage/logs/laravel.log` atau log Render). Pesan yang ditampilkan ke UI sudah
   disanitasi; detail teknis ada di log.
3. Verifikasi penyebab umum: kredensial R2, bucket/endpoint, izin tulis, ruang
   penyimpanan, dan proses yang berhenti di tengah jalan.
4. Setelah penyebab diperbaiki, jalankan backup manual dari dashboard atau
   `php artisan backup:run`, lalu verifikasi objek dan checksum.
5. Bila kegagalan berulang, jalankan `php artisan backup:verify` di staging dan
   eskalasi ke operator/Admin.
6. Lihat `docs/backup-restore-guide.md` untuk restore dan troubleshooting.
7. Pastikan scheduler benar-benar berjalan (Render Cron Job atau cron eksternal).
   Container menyediakan program supervisord `scheduler` (`autostart=false`); jangan
   mengaktifkannya bila cron eksternal sudah aktif.

Status scheduler production: **NEEDS MANUAL VERIFICATION**.

---

## 8. Pemeriksaan log dan audit trail

1. **Audit trail aplikasi**: Manager dapat melihat `GET /api/audit-logs` dan ekspor
   CSV. Event penting yang tercatat: login/logout/gagal login/lockout, manajemen
   user, upload/update/verify/reject/delete/download dokumen, perubahan system
   setting, generate laporan, backup, dan verifikasi backup.
2. **Log aplikasi**: log diredaksi dari password/token/cookie/session/secret.
   Production sebaiknya memakai `LOG_CHANNEL=stderr` (tertangkap log platform)
   atau centralized logging, dengan `LOG_LEVEL=warning`.
3. Review mingguan (minimal): login gagal berulang, lockout, perubahan role/user,
   penghapusan dokumen, perubahan system setting, kegagalan backup, dan error 5xx.
4. Jangan menyalin isi log yang memuat data pribadi ke saluran publik.

Monitoring eksternal (uptime/5xx/alert backup) belum terpasang dari repository.
Status: **NEEDS MANUAL VERIFICATION**.

---

## 9. Respons insiden keamanan

1. **Identifikasi**: catat waktu, sumber, gejala, dan komponen terdampak.
2. **Batasi dampak**:
   - Cabut session pengguna yang dicurigai (reset password/force logout sesuai
     kemampuan aplikasi).
   - Nonaktifkan akun atau token/credential yang terdampak.
   - Jangan menghapus log atau bukti.
3. **Eradikasi**: perbaiki penyebab (patch, rotasi secret, cabut akses).
4. **Pemulihan**: pulihkan dari backup terverifikasi bila data rusak; verifikasi
   integritas.
5. **Rotasi credential** yang mungkin terekspos: DB, R2, `APP_KEY`, password backup.
6. **Komunikasi**: laporkan ke pemilik risiko/institusi sesuai kebijakan.
7. **Pelajaran**: dokumentasikan kronologi, akar masalah, dan tindakan pencegahan.

Kontak dan jalur eskalasi belum ditetapkan di repository; tetapkan bersama pemilik
layanan sebelum production.

---

## 10. Pencabutan akses (offboarding)

Saat pengguna/operator tidak lagi berwenang:

1. Nonaktifkan akun aplikasi (Manager) atau ubah role; catat di audit log.
2. Cabut session aktif dengan mengubah password atau memaksa logout.
3. Hapus/revoke akses di GitHub, Render, Cloudflare R2, dan database.
4. Rotasi secret bersama yang pernah dapat diakses (mis. password backup, kredensial
   R2) bila relevan.
5. Cabut token/SSH key pribadi dan perangkat yang terdaftar.
6. Catat tanggal, pelaksana, dan daftar akses yang dicabut.

---

## 11. Checklist verifikasi manual

- [ ] MFA aktif di GitHub, Render, Cloudflare (bukti tersimpan).
- [ ] Daftar anggota dan peran tiap layanan direview; tidak ada akun bersama.
- [ ] Auto-deploy/branch protection/approval production diverifikasi.
- [ ] `SHOW GRANTS` user aplikasi dan TLS MySQL diverifikasi.
- [ ] Bucket dan kredensial R2 utama vs backup terpisah dan tidak publik.
- [ ] Scheduler backup aktif; baris backup harian `triggered_by IS NULL` status
      `completed`; alert kegagalan teruji.
- [ ] Monitoring eksternal/uptime alert (`/up`) dan review log terjadwal.
- [ ] Prosedur insiden dan offboarding disetujui pemilik layanan.
