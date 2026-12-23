<?php
declare(strict_types=1);

/**
 * Karya mahasiswa: menelusuri karya Disetujui (SRS 3.5, 3.6) dan mengelola Karya Saya (SRS 3.7).
 *
 * Review bersifat double blind (BR-13): data reviewer tidak pernah ikut di respons controller ini.
 */
final class KaryaController
{
    /** Kolom karya yang dipakai daftar dan detail, tanpa data reviewer. */
    private const KOLOM = 'k.id, k.judul, k.abstrak, k.tahun, k.status,
                           k.kategori_id, kt.nama AS kategori,
                           k.jenis_id, j.nama AS jenis,
                           u.nama AS penulis, un.nama AS universitas, un.singkatan AS universitas_singkatan,
                           k.created_at';

    private const JOIN = 'FROM karya k
                          JOIN users u ON u.id = k.user_id
                          JOIN universitas un ON un.id = u.universitas_id
                          JOIN kategori kt ON kt.id = k.kategori_id
                          JOIN jenis_karya j ON j.id = k.jenis_id';

    /**
     * GET /karya?q=&universitas=&jenis=&kategori=
     * Beranda: cari judul atau penulis, saring universitas, jenis, dan kategori (REQ-13, REQ-14).
     * Hanya karya Disetujui (REQ-15). Daftar kosong ditangani aplikasi (REQ-16).
     */
    public static function index(): void
    {
        Auth::pengguna();

        $sql = 'SELECT ' . self::KOLOM . ' ' . self::JOIN . " WHERE k.status = 'Disetujui'";
        $params = [];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' AND (k.judul LIKE :q1 OR u.nama LIKE :q2)';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }

        // Filter berupa id. Nilai kosong atau 0 berarti "Semua".
        $filter = ['universitas' => 'u.universitas_id', 'jenis' => 'k.jenis_id', 'kategori' => 'k.kategori_id'];
        foreach ($filter as $param => $kolom) {
            $id = (int) ($_GET[$param] ?? 0);
            if ($id > 0) {
                $sql .= " AND $kolom = :$param";
                $params[$param] = $id;
            }
        }

        $sql .= ' ORDER BY k.created_at DESC, k.id DESC';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        Response::ok(array_map([self::class, 'rapikan'], $stmt->fetchAll()));
    }

    /**
     * GET /karya/{id}
     * Detail karya tanpa identitas reviewer (REQ-17).
     */
    public static function show(int $id): void
    {
        $pengguna = Auth::pengguna();
        $karya = self::cariKarya($id);

        if ($karya === null || !self::bolehMelihat($karya, $pengguna)) {
            Response::error(404, 'Karya tidak ditemukan');
        }

        $stmt = Database::get()->prepare('SELECT ' . self::KOLOM . ' ' . self::JOIN . ' WHERE k.id = :id');
        $stmt->execute(['id' => $id]);
        $data = self::rapikan($stmt->fetch());

        // BR-13: selama review, identitas penulis tidak ditampilkan kepada reviewer.
        // Setelah Disetujui, karya tampil di Beranda untuk semua peran beserta penulisnya.
        if ($pengguna['role'] === 'reviewer' && $data['status'] !== 'Disetujui') {
            unset($data['penulis'], $data['universitas'], $data['universitas_singkatan']);
        }

        // REQ-30: label tombol koleksi di Detail mengikuti status koleksi mahasiswa.
        // koleksi_id berisi id koleksi jika karya ini sudah disimpan, null jika belum.
        if ($pengguna['role'] === 'mahasiswa') {
            $stmt = Database::get()->prepare('SELECT id FROM koleksi WHERE user_id = :user AND karya_id = :karya');
            $stmt->execute(['user' => $pengguna['id'], 'karya' => $id]);
            $koleksiId = $stmt->fetchColumn();
            $data['koleksi_id'] = $koleksiId === false ? null : (int) $koleksiId;
        }

        Response::ok($data);
    }

    /**
     * GET /karya/{id}/berkas
     * Mengirim file PDF untuk diunduh ke penyimpanan lokal (REQ-19)
     * atau dibaca reviewer yang ditugaskan.
     */
    public static function berkas(int $id): void
    {
        $pengguna = Auth::pengguna();
        $karya = self::cariKarya($id);

        if ($karya === null || !self::bolehMelihat($karya, $pengguna)) {
            Response::error(404, 'Karya tidak ditemukan');
        }

        $path = self::folderUnggah() . '/' . $karya['berkas'];
        if (!is_file($path)) {
            Response::error(404, 'File PDF tidak ditemukan di server');
        }

        // Nama file dari judul, tanpa nama penulis, supaya PDF tetap anonim.
        $nama = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $karya['judul']), '-');
        $nama = substr($nama !== '' ? $nama : 'karya-' . $id, 0, 80) . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nama . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /**
     * GET /karya/saya?q=
     * Karya milik mahasiswa beserta status dan alasan penolakan,
     * tanpa identitas reviewer (REQ-22, REQ-29).
     */
    public static function saya(): void
    {
        $pengguna = Auth::pengguna('mahasiswa');

        $sql = 'SELECT k.id, k.judul, k.abstrak, k.tahun, k.status, k.alasan_penolakan,
                       k.kategori_id, kt.nama AS kategori, k.jenis_id, j.nama AS jenis,
                       k.created_at, k.updated_at
                  FROM karya k
                  JOIN kategori kt ON kt.id = k.kategori_id
                  JOIN jenis_karya j ON j.id = k.jenis_id
                 WHERE k.user_id = :user';
        $params = ['user' => $pengguna['id']];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND k.judul LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        $sql .= ' ORDER BY k.created_at DESC, k.id DESC';

        $stmt = Database::get()->prepare($sql);
        $stmt->execute($params);

        Response::ok(array_map([self::class, 'rapikan'], $stmt->fetchAll()));
    }

    /**
     * POST /karya (multipart/form-data)
     * Field: judul, abstrak, tahun, kategori_id, jenis_id, berkas (PDF maks. 10 MB).
     * Reviewer dipilih otomatis oleh server (REQ-23..26, BR-12).
     */
    public static function store(): void
    {
        $pengguna = Auth::pengguna('mahasiswa');
        $data = self::validasiForm(true);

        $db = Database::get();
        $stmt = $db->prepare('SELECT universitas_id FROM users WHERE id = :id');
        $stmt->execute(['id' => $pengguna['id']]);
        $universitasId = (int) $stmt->fetchColumn();

        $reviewerId = self::pilihReviewer($universitasId, $data['kategori_id']);
        if ($reviewerId === null) {
            Response::error(422, 'Belum ada reviewer di universitas');
        }

        $namaFile = self::simpanPdf();
        try {
            $stmt = $db->prepare(
                'INSERT INTO karya (user_id, reviewer_id, kategori_id, jenis_id, judul, abstrak, tahun, berkas)
                 VALUES (:user, :reviewer, :kategori, :jenis, :judul, :abstrak, :tahun, :berkas)'
            );
            $stmt->execute([
                'user'     => $pengguna['id'],
                'reviewer' => $reviewerId,
                'kategori' => $data['kategori_id'],
                'jenis'    => $data['jenis_id'],
                'judul'    => $data['judul'],
                'abstrak'  => $data['abstrak'],
                'tahun'    => $data['tahun'],
                'berkas'   => $namaFile,
            ]);
        } catch (Throwable $e) {
            // Data gagal disimpan: file yang sudah terlanjur dipindah ikut dibuang.
            @unlink(self::folderUnggah() . '/' . $namaFile);
            throw $e;
        }

        Response::created(['id' => (int) $db->lastInsertId()], 'Karya berhasil diunggah dan menunggu review');
    }

    /**
     * POST /karya/{id} (multipart/form-data)
     * Mengubah karya sendiri; file PDF baru bersifat opsional.
     * Status kembali Menunggu, alasan penolakan dihapus, reviewer tetap sama (REQ-27, BR-11).
     */
    public static function update(int $id): void
    {
        $pengguna = Auth::pengguna('mahasiswa');
        $karya = self::karyaMilik($id, $pengguna['id']);
        $data = self::validasiForm(false);

        $fileBaru = self::adaFile() ? self::simpanPdf() : null;
        try {
            $stmt = Database::get()->prepare(
                "UPDATE karya
                    SET kategori_id = :kategori, jenis_id = :jenis, judul = :judul, abstrak = :abstrak,
                        tahun = :tahun, berkas = :berkas, status = 'Menunggu', alasan_penolakan = NULL
                  WHERE id = :id"
            );
            $stmt->execute([
                'kategori' => $data['kategori_id'],
                'jenis'    => $data['jenis_id'],
                'judul'    => $data['judul'],
                'abstrak'  => $data['abstrak'],
                'tahun'    => $data['tahun'],
                'berkas'   => $fileBaru ?? $karya['berkas'],
                'id'       => $id,
            ]);
        } catch (Throwable $e) {
            if ($fileBaru !== null) {
                @unlink(self::folderUnggah() . '/' . $fileBaru);
            }
            throw $e;
        }

        // File lama baru dihapus setelah data berhasil diubah.
        if ($fileBaru !== null) {
            @unlink(self::folderUnggah() . '/' . $karya['berkas']);
        }

        Response::ok(['id' => $id], 'Karya berhasil diubah dan menunggu review ulang');
    }

    /**
     * DELETE /karya/{id}
     * Menghapus karya sendiri beserta file PDF; koleksi dan karya pilihan terkait
     * ikut terhapus lewat ON DELETE CASCADE (REQ-28, BR-11).
     */
    public static function destroy(int $id): void
    {
        $pengguna = Auth::pengguna('mahasiswa');
        $karya = self::karyaMilik($id, $pengguna['id']);

        $stmt = Database::get()->prepare('DELETE FROM karya WHERE id = :id');
        $stmt->execute(['id' => $id]);

        @unlink(self::folderUnggah() . '/' . $karya['berkas']);

        Response::ok(null, 'Karya berhasil dihapus');
    }

    // -----------------------------------------------------------------
    // Pembantu
    // -----------------------------------------------------------------

    /** Data mentah satu karya (termasuk pemilik, reviewer, dan nama file) untuk cek akses. */
    private static function cariKarya(int $id): ?array
    {
        $stmt = Database::get()->prepare('SELECT id, user_id, reviewer_id, judul, status, berkas FROM karya WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $karya = $stmt->fetch();
        return $karya === false ? null : $karya;
    }

    /**
     * Karya Disetujui boleh dilihat semua peran (REQ-15).
     * Selain itu hanya pemiliknya, reviewer yang ditugaskan, atau admin.
     * Peran ikut dicek karena id mahasiswa dan id reviewer berasal dari tabel berbeda.
     */
    private static function bolehMelihat(array $karya, array $pengguna): bool
    {
        return $karya['status'] === 'Disetujui'
            || $pengguna['role'] === 'admin'
            || ($pengguna['role'] === 'mahasiswa' && (int) $karya['user_id'] === $pengguna['id'])
            || ($pengguna['role'] === 'reviewer' && (int) $karya['reviewer_id'] === $pengguna['id']);
    }

    /** Menyamakan tipe data di JSON: id dan tahun sebagai angka. */
    private static function rapikan(array $row): array
    {
        foreach (['id', 'tahun', 'kategori_id', 'jenis_id'] as $kolom) {
            if (isset($row[$kolom])) {
                $row[$kolom] = (int) $row[$kolom];
            }
        }
        return $row;
    }

    private static function folderUnggah(): string
    {
        return rtrim((string) Database::config()['upload']['dir'], '/\\');
    }

    /**
     * Memeriksa isi form unggah/ubah (REQ-23).
     * File PDF wajib saat unggah ($fileWajib = true) dan opsional saat ubah.
     */
    private static function validasiForm(bool $fileWajib): array
    {
        // Request yang melebihi post_max_size membuat $_POST dan $_FILES kosong.
        $batasPost = self::keByte((string) ini_get('post_max_size'));
        if ($batasPost > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $batasPost) {
            Response::error(422, 'Ukuran file maksimal 10 MB');
        }

        $judul      = Request::str($_POST, 'judul');
        $abstrak    = Request::str($_POST, 'abstrak');
        $tahun      = Request::str($_POST, 'tahun');
        $kategoriId = Request::str($_POST, 'kategori_id');
        $jenisId    = Request::str($_POST, 'jenis_id');

        if ($judul === '' || $abstrak === '' || $tahun === '' || $kategoriId === '' || $jenisId === ''
            || ($fileWajib && !self::adaFile())) {
            Response::error(422, 'Semua data wajib diisi');
        }
        if (mb_strlen($judul) > 255) {
            Response::error(422, 'Judul maksimal 255 karakter');
        }
        if (!ctype_digit($tahun) || (int) $tahun < 1901 || (int) $tahun > (int) date('Y')) {
            Response::error(422, 'Tahun tidak valid');
        }
        if (!ctype_digit($kategoriId) || !self::ada('kategori', (int) $kategoriId)) {
            Response::error(422, 'Kategori tidak ditemukan');
        }
        if (!ctype_digit($jenisId) || !self::ada('jenis_karya', (int) $jenisId)) {
            Response::error(422, 'Jenis karya tidak ditemukan');
        }
        if (self::adaFile()) {
            self::cekPdf();
        }

        return [
            'judul'       => $judul,
            'abstrak'     => $abstrak,
            'tahun'       => (int) $tahun,
            'kategori_id' => (int) $kategoriId,
            'jenis_id'    => (int) $jenisId,
        ];
    }

    /** true bila request membawa field file "berkas" (berhasil atau gagal terunggah). */
    private static function adaFile(): bool
    {
        return isset($_FILES['berkas']) && ($_FILES['berkas']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /** File harus PDF asli dan maksimal 10 MB (REQ-23, SRS 5.1). */
    private static function cekPdf(): void
    {
        $file = $_FILES['berkas'];

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || $file['size'] > (int) Database::config()['upload']['max_bytes']) {
            Response::error(422, 'Ukuran file maksimal 10 MB');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            Response::error(422, 'File gagal diunggah, silakan coba lagi');
        }

        // Cek isi file, bukan hanya ekstensinya: PDF selalu diawali "%PDF-".
        $awal = (string) file_get_contents($file['tmp_name'], false, null, 0, 5);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if ($awal !== '%PDF-' || $mime !== 'application/pdf') {
            Response::error(422, 'File harus berformat PDF');
        }
    }

    /** Memindahkan PDF ke uploads/karya dengan nama acak, lalu mengembalikan nama filenya. */
    private static function simpanPdf(): string
    {
        $folder = self::folderUnggah();
        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new RuntimeException('Folder unggahan tidak dapat dibuat');
        }

        // Nama acak: tidak bisa ditebak dan tidak memuat nama atau NIM penulis.
        $nama = bin2hex(random_bytes(16)) . '.pdf';
        if (!move_uploaded_file($_FILES['berkas']['tmp_name'], $folder . '/' . $nama)) {
            throw new RuntimeException('File PDF gagal disimpan');
        }
        return $nama;
    }

    /**
     * Memilih reviewer dari universitas mahasiswa (REQ-24, BR-12):
     * 1. keahlian sesuai kategori didahulukan,
     * 2. lalu jumlah karya Menunggu paling sedikit,
     * 3. bila masih sama, id terkecil.
     * Bila tidak ada keahlian yang sesuai, urutan 2 dan 3 tetap memilih reviewer lain.
     * Mengembalikan null bila universitas belum punya reviewer (REQ-25).
     */
    private static function pilihReviewer(int $universitasId, int $kategoriId): ?int
    {
        $stmt = Database::get()->prepare(
            "SELECT r.id
               FROM reviewer r
               LEFT JOIN karya k ON k.reviewer_id = r.id AND k.status = 'Menunggu'
              WHERE r.universitas_id = :universitas
              GROUP BY r.id, r.kategori_id
              ORDER BY (r.kategori_id = :kategori) DESC, COUNT(k.id) ASC, r.id ASC
              LIMIT 1"
        );
        $stmt->execute(['universitas' => $universitasId, 'kategori' => $kategoriId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    private static function ada(string $tabel, int $id): bool
    {
        // Nama tabel hanya berasal dari kode di atas, bukan dari input pengguna.
        $stmt = Database::get()->prepare("SELECT 1 FROM $tabel WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetchColumn() !== false;
    }

    /** Mengubah nilai php.ini seperti "40M" menjadi byte. */
    private static function keByte(string $nilai): int
    {
        $angka = (int) $nilai;
        return match (strtoupper(substr(trim($nilai), -1))) {
            'G' => $angka * 1024 ** 3,
            'M' => $angka * 1024 ** 2,
            'K' => $angka * 1024,
            default => $angka,
        };
    }

    /** Karya yang akan diubah atau dihapus harus ada dan milik mahasiswa ini (BR-11). */
    private static function karyaMilik(int $id, int $userId): array
    {
        $karya = self::cariKarya($id);
        if ($karya === null) {
            Response::error(404, 'Karya tidak ditemukan');
        }
        if ((int) $karya['user_id'] !== $userId) {
            Response::error(403, 'Anda hanya dapat mengelola karya milik sendiri');
        }
        return $karya;
    }
}