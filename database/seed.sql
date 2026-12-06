-- =====================================================================
-- RisTI - data awal
-- Jalankan SETELAH risti.sql (import dari dalam database risti).
--
-- Sesuai Asumsi SRS: universitas diimpor dari PDDikti dan akun admin
-- dibuat langsung di database. Kategori dan jenis karya diisi admin
-- melalui menu Data Master.
--
-- Kode PT diambil dari dokumen LLDIKTI "Pengumuman Klasterisasi
-- Perguruan Tinggi Akademik Tahun 2025" dan Lampiran surat
-- 0285/C4/AL.04/2025. Cek ulang di https://pddikti.kemdiktisaintek.go.id
-- =====================================================================

USE risti;

INSERT INTO universitas (kode_pt, nama, singkatan, kota) VALUES
  ('051007', 'Universitas Muhammadiyah Yogyakarta', 'UMY',    'Bantul'),
  ('001001', 'Universitas Gadjah Mada',             'UGM',    'Sleman'),
  ('051001', 'Universitas Islam Indonesia',         'UII',    'Sleman'),
  ('001038', 'Universitas Negeri Yogyakarta',       'UNY',    'Sleman'),
  ('051013', 'Universitas Ahmad Dahlan',            'UAD',    'Yogyakarta'),
  ('051024', 'Universitas Amikom Yogyakarta',       'Amikom', 'Sleman'),
  ('061008', 'Universitas Muhammadiyah Surakarta',  'UMS',    'Sukoharjo'),
  ('071024', 'Universitas Muhammadiyah Malang',     'UMM',    'Malang'),
  ('001019', 'Universitas Brawijaya',               'UB',     'Malang');

-- Akun admin dibuat langsung di database (BR-01).
-- Email: admin@risti.id  |  Password: admin123  (hash bcrypt dari password_hash PHP)
INSERT INTO users (universitas_id, nama, nim, email, password_hash, role) VALUES
  (NULL, 'Admin RisTI', NULL, 'admin@risti.id',
   '$2y$10$HIw8DaClk/uDbU.j0cqCteqbL1hrVIPwB82aBH3EToGwIvhU.DNLi', 'admin');