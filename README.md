# RisTI API: Backend Riset Teknologi Informasi

REST API untuk aplikasi Android **RisTI**, repositori karya ilmiah Teknologi Informasi
(skripsi, jurnal, makalah) lintas perguruan tinggi yang terdaftar di PDDikti.

Proyek Akhir Pemrograman Aplikasi Mobile (PAM) 2026, Universitas Muhammadiyah Yogyakarta.

| | |
|---|---|
| Nama | Basna Yanti Djakiman |
| NIM | 20240140238 |
| Repo aplikasi Android | https://github.com/Basnayanti07/0238_RisTI |

## 1. Teknologi

- PHP 8 + Apache (XAMPP)
- MySQL / MariaDB, diakses dengan PDO (prepared statement)
- Autentikasi JWT (`firebase/php-jwt`): access token 15 menit, refresh token 7 hari
- Composer untuk dependensi
- Postman untuk pengujian endpoint

## 2. Struktur Folder

```
0238_API_RisTI/
├── config/        konfigurasi database dan JWT
├── controllers/   logika tiap endpoint
├── database/      skema tabel (risti.sql) dan data awal (seed.sql)
├── helpers/       fungsi bantu (response JSON, request, JWT, router)
├── middleware/    pengecekan token dan role
├── postman/       koleksi Postman untuk uji API
├── public/        pintu masuk API (index.php)
├── routes/        daftar endpoint
└── uploads/karya/ berkas PDF karya (tidak ikut ke Git)
```

## 3. Cara Menjalankan

1. Clone repo ini ke `C:\xampp\htdocs\`.
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka phpMyAdmin, lalu import `database/risti.sql`, kemudian `database/seed.sql`.
4. Salin `config/config.example.php` menjadi `config/config.php`, lalu isi `jwt.secret`.
5. Di folder project, jalankan `composer install`.
6. Uji di browser: `http://localhost/0238_API_RisTI/universitas`
7. Untuk uji lengkap, import `postman/RisTI.postman_collection.json` ke Postman.

## 4. Endpoint

Daftar endpoint diperbarui setiap sprint.

| Method | Endpoint | Keterangan | Akses |
|---|---|---|---|
| POST | `/auth/register` | Registrasi akun mahasiswa | Publik |
| POST | `/auth/login` | Login mahasiswa, reviewer, admin; mengembalikan access token (15 menit) dan refresh token (7 hari) | Publik |
| POST | `/auth/refresh` | Access token baru dari refresh token | Publik |
| POST | `/auth/logout` | Menghapus refresh token di database | Semua peran |
| GET | `/universitas` | Daftar universitas, mendukung pencarian `?q=` | Publik |
| GET | `/kategori` | Daftar kategori karya | Semua peran |
| GET | `/jenis-karya` | Daftar jenis karya | Semua peran |
| GET | `/karya-pilihan` | Banner karya pilihan (selain admin hanya karya Disetujui) | Semua peran |
| GET | `/karya?q=&universitas=&jenis=&kategori=` | Cari judul atau penulis dan saring karya Disetujui | Semua peran |
| GET | `/karya/{id}` | Detail karya tanpa identitas reviewer; tanpa identitas penulis bagi reviewer selama review | Semua peran |
| GET | `/karya/{id}/berkas` | Unduh file PDF karya | Semua peran |
| GET | `/karya/saya?q=` | Karya milik sendiri beserta status dan alasan penolakan | Mahasiswa |
| POST | `/karya` | Unggah karya (multipart, PDF maks. 10 MB); reviewer dipilih otomatis | Mahasiswa |
| POST | `/karya/{id}` | Ubah karya (multipart, PDF opsional); status kembali Menunggu | Mahasiswa |
| DELETE | `/karya/{id}` | Hapus karya beserta file PDF, koleksi, dan karya pilihan terkait | Mahasiswa |
| GET | `/review/karya?status=&q=` | Karya yang ditugaskan per status beserta jumlahnya, tanpa identitas penulis | Reviewer |
| PATCH | `/review/karya/{id}/status` | Setujui, atau tolak dengan alasan minimal 10 karakter | Reviewer |

Endpoint terproteksi memakai header `Authorization: Bearer <access_token>`.
Token kedaluwarsa dibalas `401` dengan `"code": "token_expired"`; peran yang tidak berhak dibalas `403`.
Unggah dan ubah karya memakai `multipart/form-data` dengan method POST, karena PHP tidak membaca file pada request PUT.

## 5. Progress Mingguan (Weekly Progress)

Berikut linimasa pengembangan backend RisTI berdasarkan riwayat git commit:

### 📅 Minggu 1 (4 – 10 Desember 2026)

- **Inisialisasi Repo** (`2f2f420`): README, `.gitignore`, dan struktur folder project.
- **Database** (`d4c20a5`, `cbf5f44`): skema 9 tabel sesuai Kamus Data, data universitas hasil impor PDDikti, dan akun admin.
- **Kerangka REST API** (`fd1134b`, `ffc0765`, `a090352`, `34e12f2`, `990cd50`, `8c4d714`): konfigurasi, koneksi PDO dengan prepared statement, format respons JSON seragam, router dengan parameter `{id}`, front controller, dan `.htaccess` yang melindungi folder internal.
- **Endpoint Universitas** (`f18a70e`): `GET /universitas?q=` untuk pilihan universitas saat registrasi dan filter Beranda (REQ-01, REQ-13).
- **Dependensi & Pengujian** (`94c0ee7`, `082a6bf`): library `firebase/php-jwt` untuk autentikasi dan koleksi Postman.

### 📅 Minggu 2 (11 – 17 Desember 2026)

- **Pembantu Request dan JWT** (`64a47cd`, `2e81588`): membaca body JSON dan header Bearer; access token HS256 15 menit dan refresh token acak 7 hari yang disimpan sebagai hash SHA-256.
- **Middleware Auth** (`1e51350`): menolak request tanpa token atau token tidak valid (401) dan peran yang tidak berhak (403).
- **Registrasi** (`dd7c0d8`): akun mahasiswa dengan validasi data kosong, NIM, email, password minimal 8 karakter, serta email dan NIM unik (REQ-01..03, BR-07).
- **Login tiga peran** (`e4ed16d`): satu tombol Masuk, akun dicari di tabel users lalu reviewer (REQ-05..07).
- **Refresh dan Logout** (`a552a0c`, `202410a`): access token baru tanpa login ulang dan penghapusan refresh token saat keluar (REQ-08..10).
- **Dokumentasi** (`171ffcf`): koleksi Postman folder Auth dengan variabel token otomatis.

### 📅 Minggu 3 (18 – 24 Desember 2026)

- **Data referensi** (`1ae9616`): `GET /kategori` dan `GET /jenis-karya` untuk pilihan form unggah dan filter Beranda.
- **Karya pilihan** (`3cd4c10`): `GET /karya-pilihan` untuk banner Beranda; selain admin hanya menampilkan karya Disetujui (REQ-12, REQ-15).
- **Menelusuri karya** (`b61f899`, `870beea`): daftar karya Disetujui, pencarian judul atau penulis, filter universitas, jenis, dan kategori, detail tanpa identitas reviewer, serta unduh PDF (REQ-13..17, REQ-19).
- **Karya Saya** (`ccc4753`, `8c012a1`, `1e84025`, `1799dc9`):
  - daftar dan pencarian karya sendiri beserta status dan alasan penolakan (REQ-22, REQ-29);
  - unggah multipart: PDF diperiksa dari isinya (maks. 10 MB), disimpan dengan nama acak, dan reviewer dipilih otomatis dari universitas yang sama (keahlian sesuai kategori, lalu karya Menunggu paling sedikit, lalu id terkecil) (REQ-23..26);
  - ubah: file PDF opsional, status kembali Menunggu, alasan penolakan dihapus, reviewer tetap sama (REQ-27);
  - hapus beserta file PDF; koleksi dan karya pilihan ikut terhapus (REQ-28).
- **Review double blind** (`d253ecb`, `e741e48`, `057e5b1`): detail karya tanpa identitas penulis bagi reviewer selama review (BR-13), daftar karya yang ditugaskan per status beserta jumlahnya (REQ-37), serta setujui dan tolak dengan alasan minimal 10 karakter; karya milik reviewer lain ditolak (REQ-39..41).
- **Dokumentasi**: tabel endpoint diperbarui dan koleksi Postman folder Karya dan Review.