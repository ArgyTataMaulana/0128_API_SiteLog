# 0128_API_SiteLog

Backend REST API untuk aplikasi Android **SiteLog** (Manajemen Progres dan Dokumentasi Lapangan Proyek Konstruksi), Project Akhir mata kuliah Pengembangan Aplikasi Mobile (PAM) 2026, Program Studi Teknologi Informasi, Universitas Muhammadiyah Yogyakarta.

- **Mobile Repository:** [0128_SiteLog](https://github.com/ArgyTataMaulana/0128_SiteLog)

## Tech Stack

- **Bahasa & Runtime:** PHP 8.0+ (kompatibel PHP 8.2+)
- **Database:** MySQL / MariaDB (InnoDB, `utf8mb4`) dengan 4 tabel utama: `Users`, `Projects`, `ProjectTasks`, dan `Documentations`
- **Akses Data:** PDO MySQL (*prepared statements*)
- **Keamanan & Autentikasi:** `password_hash` (bcrypt), JWT (`firebase/php-jwt`) untuk Access Token (15 menit) dan Refresh Token (7 hari ter-hash), serta RBAC (`SUPERVISOR` dan `CREW`)

## Status Pengerjaan Backend

| Tahap | Modul / Pekerjaan | Status |
|---|---|---|
| Gate 0 | Kerangka REST API PHP, konfigurasi `.env`, `firebase/php-jwt`, dan `/api/health` | Selesai |
| Gate 1 | Skema database MySQL (`database/schema.sql`), seeding (`database/seed.sql`), dan koneksi PDO | Selesai |
| Gate 2 | Autentikasi (JWT, Refresh Token, single-session) dan middleware RBAC | Selesai |
| Gate 3 | CRUDS Proyek, Task/WBS, Crew/PIC, dan kalkulasi progres otomatis | Selesai |
| Gate 4 | CRUDS Dokumentasi foto (multipart/UUID), Verifikasi mutu, dan Rekap laporan | Selesai |

## Progress Mingguan (Pertemuan 9 - 16)

### Pertemuan 9
- Penentuan tema proyek akhir SiteLog, ruang lingkup sistem, pembagian 2 peran (`SUPERVISOR` dan `CREW`), serta perumusan 5 aturan bisnis utama (`BR-1` s.d. `BR-5`) dan kebutuhan 4 entitas data tanpa Room.

### Pertemuan 10
- Perancangan spesifikasi 20 endpoint REST API (`/api/auth`, `/projects`, `/tasks`, `/crew`, `/documentations`, `/uploads`, `/report`), struktur respons JSON seragam, serta kebijakan keamanan JWT 15 menit + Refresh Token 7 hari (single-session) dan RBAC 403.

### Pertemuan 11
- Penyelarasan alur backend terhadap 39 Use Case (`UC-01` s.d. `UC-39`) dan 32 Activity Diagram (`AD-01` s.d. `AD-32`), termasuk validasi file upload (JPEG/PNG maks 5 MB HTTP 413) dan kalkulasi progres otomatis (`BR-3` dan `BR-4`).

### Pertemuan 12
- Revisi dan finalisasi kamus data MySQL InnoDB (`Users`, `Projects`, `ProjectTasks`, `Documentations`), ERD Konseptual (Notasi Chen), Diagram Relasi Antar Tabel beserta aturan `ON DELETE CASCADE/SET NULL/RESTRICT`, dan skenario seeding awal pada dokumen SRS.

### Pertemuan 13 (14 Desember 2026)
- **Setup Kerangka API & Konfigurasi** (`09127d9`, `5e11944`): Inisialisasi struktur backend PHP, konfigurasi `composer.json` (`firebase/php-jwt`), loader `.env`, helper respons JSON seragam (`Response.php`), endpoint `/api/health`, serta `.gitignore` untuk repo API.
- **Skema Database MySQL & Seeding** (`84e7937`, `8996923`, `a5c2795`): Pembuatan 4 tabel relasional InnoDB (`Users`, `Projects`, `ProjectTasks`, `Documentations`), skrip seeding akun uji (1 Supervisor, 3 Crew, 1 proyek contoh, 3 task lintas kategori), serta koneksi PDO MySQL yang dicek langsung pada `/api/health`.
- **Autentikasi JWT & Middleware RBAC** (`f52ed3d`, `68c1ad2`, `786b5a7`, `5e2fd12`): Implementasi `JwtHelper` (Access Token 15 menit dan Refresh Token 7 hari), `AuthMiddleware` (verifikasi Bearer 401 dan penegakan peran 403), serta 4 endpoint AUTH (`/api/auth/register`, `/api/auth/login`, `/api/auth/refresh`, `/api/auth/logout`) dengan bcrypt dan aturan single-session.
- **Backend CRUDS Proyek, WBS, Crew & PIC** (`f9610c9`, `e18a448`, `f1275e7`, `c68cc8a`, `91a8922`, `23f6f17`): Implementasi `ProgressService` (`BR-3` dan `BR-4`), `ProjectController` (CRUDS proyek, filter peran Crew, validasi tanggal, `total_tasks_count`/`completed_tasks_count`, cascade delete), `TaskController` (CRUDS WBS, filter kategori, edit PIC opsional, status `Pending`/`In Progress` Crew, konsistensi 403), `CrewController` (daftar Crew + `active_task_count`, ubah spesialisasi, penugasan/pencopotan PIC), serta global exception handler JSON 500 di `public/index.php`.
- **Backend CRUDS Dokumentasi, Verifikasi & Rekap Laporan** (`3eb64f1`, `5de909f`, `1bff3e9`, `c8367dd`): Implementasi `DocumentationController` (upload multipart UUID, validasi MIME JPEG/PNG dan batas 5 MB HTTP 413, serve foto `/api/uploads/{filename}` dengan cek akses Crew, galeri + filter, ubah caption dengan reset `Rejected -> Pending`, hapus dokumentasi belum `Approved`), `VerificationController` (antrean verifikasi, Approve/Reject dengan catatan wajib saat Rejected, hapus catatan evaluasi beserta rollback otomatis `BR-3`/`BR-4`, dan rekap laporan proyek untuk ekspor CSV).

### Pertemuan 14 - 16 (Target Berikutnya)
- Seluruh endpoint Backend SRS telah selesai; fokus berikutnya adalah pengujian integrasi end-to-end bersama aplikasi Android Jetpack Compose pada repository [0128_SiteLog](https://github.com/ArgyTataMaulana/0128_SiteLog) dan penyempurnaan sebelum presentasi.

## Cara Menjalankan Lokal (XAMPP)

1. Jalankan layanan **MySQL** di XAMPP Control Panel.
2. Import skema database dan data awal dari root folder repo ini (atau lewat menu Import di `http://localhost/phpmyadmin`):
   ```powershell
   Get-Content -Raw -Encoding UTF8 "database\schema.sql" | & "C:\xampp\mysql\bin\mysql.exe" -u root --default-character-set=utf8mb4
   Get-Content -Raw -Encoding UTF8 "database\seed.sql" | & "C:\xampp\mysql\bin\mysql.exe" -u root --default-character-set=utf8mb4
   ```
3. Salin `.env.example` menjadi `.env`, lalu isi kredensial MySQL dan `JWT_SECRET`.
4. Pasang dependensi Composer (`firebase/php-jwt`):
   ```powershell
   composer install
   ```
5. Jalankan PHP Built-in Server (dengan router `public\index.php` agar rute `/api/uploads/*.jpg` ikut diproses):
   ```powershell
   C:\xampp\php\php.exe -S 0.0.0.0:8000 -t public public\index.php
   ```
6. Verifikasi server dan database melalui `http://127.0.0.1:8000/api/health`.

## Akun Uji Coba (Seeding)

| Peran | Nama | Email | Password | Spesialisasi |
|---|---|---|---|---|
| SUPERVISOR | Budi Santoso | `supervisor@sitelog.id` | `Supervisor123!` | Struktur Fisik |
| CREW | Andi Pratama | `andi.crew@sitelog.id` | `Crew123!` | Struktur Fisik |
| CREW | Rina Kusuma | `rina.k3@sitelog.id` | `Crew123!` | K3 Safety |
| CREW | Dedi Wijaya | `dedi.logistik@sitelog.id` | `Crew123!` | Umum/Logistik |

## Endpoint Tersedia

- `GET /api/health`: pengecekan status server PHP dan koneksi MySQL.
- `POST /api/auth/register`: registrasi akun baru (otomatis peran `CREW`, validasi input 422, password bcrypt).
- `POST /api/auth/login`: login dengan Access Token JWT (15 menit), Refresh Token (7 hari), dan single-session.
- `POST /api/auth/refresh`: pembaruan Access Token dan rotasi Refresh Token.
- `POST /api/auth/logout`: pencabutan sesi (mengosongkan `Users.refresh_token`).
- `GET /api/projects?search=`, `GET /api/projects/{id}`: daftar, pencarian, dan detail proyek (otomatis difilter sesuai peran).
- `POST /api/projects`, `PUT /api/projects/{id}`, `DELETE /api/projects/{id}`: tambah, ubah, dan hapus proyek secara cascade (khusus Supervisor).
- `GET /api/projects/{id}/tasks?search=&category=`: daftar, pencarian, dan filter kategori task per proyek.
- `POST /api/projects/{id}/tasks`, `DELETE /api/tasks/{id}`: tambah dan hapus task dengan hitung ulang progres proyek (khusus Supervisor).
- `PUT /api/tasks/{id}`: ubah detail task (Supervisor, tanpa status `Completed` manual) atau ubah status `Pending`/`In Progress` task sendiri (Crew).
- `GET /api/crew?search=`, `PUT /api/crew/{id}`: daftar dan pencarian Crew beserta jumlah task aktif serta ubah spesialisasi (khusus Supervisor).
- `PUT /api/tasks/{id}/assignee`, `DELETE /api/tasks/{id}/assignee`: tetapkan, ganti, dan copot PIC Crew pada task (khusus Supervisor).
- `GET /api/tasks/{id}/documentations?search=&incident=&status=`: galeri, pencarian, dan filter dokumentasi per task.
- `POST /api/tasks/{id}/documentations`: unggah foto bukti lapangan (`multipart/form-data`, JPEG/PNG maks 5 MB HTTP 413, nama acak UUID, khusus Crew PIC task).
- `PUT /api/documentations/{id}`, `DELETE /api/documentations/{id}`: ubah caption (`Rejected -> Pending`) dan hapus dokumentasi milik sendiri selama belum `Approved` (khusus Crew).
- `GET /api/uploads/{filename}`: mengambil berkas foto dokumentasi terautentikasi (dengan validasi kepemilikan untuk Crew).
- `GET /api/documentations?status=&search=`: daftar antrean verifikasi dokumentasi lintas proyek (khusus Supervisor).
- `PUT /api/documentations/{id}/review`, `DELETE /api/documentations/{id}/review`: memberi/mengubah keputusan Approve/Reject atau menghapus catatan evaluasi dengan pembaruan status task dan progres proyek otomatis (`BR-3` dan `BR-4`, khusus Supervisor).
- `GET /api/projects/{id}/report`: mengambil ringkasan rekap laporan proyek per task sebagai sumber ekspor CSV lokal (khusus Supervisor).
