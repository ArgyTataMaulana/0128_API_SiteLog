-- ============================================================================
-- SiteLog v1.0 - Data Awal (Seeding) untuk Pengujian & Demonstrasi
-- Acuan: SiteLog_SRS_0128 v1.2 (REQ-DB-02 & NFR-QUAL-05)
--
-- Akun Uji:
--   Supervisor : supervisor@sitelog.id    / Supervisor123!
--   Crew 1     : andi.crew@sitelog.id     / Crew123!
--   Crew 2     : rina.k3@sitelog.id       / Crew123!
--   Crew 3     : dedi.logistik@sitelog.id / Crew123!
-- ============================================================================

USE `sitelog_db`;

-- 1. Seeding Pengguna (1 Supervisor + 3 Crew mewakili 3 spesialisasi)
INSERT INTO `Users` (`id`, `name`, `email`, `password_hash`, `role`, `specialization`) VALUES
(1, 'Budi Santoso', 'supervisor@sitelog.id', '$2y$10$bnDLlpDiBZu98aH.tnR1/.s3lEIFhKUfn1txbCSnkkcn.JcvprAlO', 'SUPERVISOR', 'Struktur Fisik'),
(2, 'Andi Pratama', 'andi.crew@sitelog.id', '$2y$10$GNZ1KYWkRDo5PzORx/q2T.NMvgBsgDyOslGAlrxBmgc8mEEsWRrBC', 'CREW', 'Struktur Fisik'),
(3, 'Rina Kusuma', 'rina.k3@sitelog.id', '$2y$10$GNZ1KYWkRDo5PzORx/q2T.NMvgBsgDyOslGAlrxBmgc8mEEsWRrBC', 'CREW', 'K3 Safety'),
(4, 'Dedi Wijaya', 'dedi.logistik@sitelog.id', '$2y$10$GNZ1KYWkRDo5PzORx/q2T.NMvgBsgDyOslGAlrxBmgc8mEEsWRrBC', 'CREW', 'Umum/Logistik');

-- 2. Seeding Proyek Contoh (progress_percent = 0.00 sesuai BR-4 karena belum ada task Completed)
INSERT INTO `Projects` (`id`, `name`, `client`, `location`, `start_date`, `target_end_date`, `status`, `progress_percent`, `created_by`) VALUES
(1, 'Pembangunan Gedung Laboratorium Teknik UMY', 'Universitas Muhammadiyah Yogyakarta', 'Kasihan, Bantul, Yogyakarta', '2026-11-01', '2027-03-31', 'Ongoing', 0.00, 1);

-- 3. Seeding Item Pekerjaan / WBS (3 task mewakili ketiga kategori SRS)
INSERT INTO `ProjectTasks` (`id`, `project_id`, `title`, `description`, `category`, `due_date`, `status`, `assignee_id`) VALUES
(1, 1, 'Pengecoran Kolom Lantai 2', 'Pengecoran kolom utama zona A-B dengan beton mutu K-300 serta pengecekan ketegakan bekisting.', 'Struktur Fisik', '2026-12-28', 'In Progress', 2),
(2, 1, 'Inspeksi APD dan Jaring Pengaman Scaffolding', 'Pemeriksaan kelengkapan helm, rompi, full-body harness, serta kekencangan jaring pengaman lantai 2.', 'K3 Safety', '2026-12-25', 'Pending', 3),
(3, 1, 'Penerimaan dan Penataan Material Besi Beton', 'Pengecekan surat jalan, diameter tulangan D13/D16, dan penataan stok di area gudang lapangan.', 'Umum/Logistik', '2026-12-30', 'Pending', 4);
