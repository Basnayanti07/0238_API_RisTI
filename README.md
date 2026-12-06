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
├── helpers/       fungsi bantu (response JSON, router)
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
| GET | `/universitas` | Daftar universitas, mendukung pencarian `?q=` | Publik |

## 5. Progress Mingguan (Weekly Progress)

Berikut linimasa pengembangan backend RisTI berdasarkan riwayat git commit:

### 📅 Minggu 1 (4 – 10 Desember 2026)

- **Inisialisasi Repo** (`2f2f420`): README, `.gitignore`, dan struktur folder project.
- **Database** (`d4c20a5`, `cbf5f44`): skema 9 tabel sesuai Kamus Data, data universitas hasil impor PDDikti, dan akun admin.
- **Kerangka REST API** (`fd1134b`, `ffc0765`, `a090352`, `34e12f2`, `990cd50`, `8c4d714`): konfigurasi, koneksi PDO dengan prepared statement, format respons JSON seragam, router dengan parameter `{id}`, front controller, dan `.htaccess` yang melindungi folder internal.
- **Endpoint Universitas** (`f18a70e`): `GET /universitas?q=` untuk pilihan universitas saat registrasi dan filter Beranda (REQ-01, REQ-13).
- **Dependensi & Pengujian** (`94c0ee7`, `082a6bf`): library `firebase/php-jwt` untuk autentikasi dan koleksi Postman.