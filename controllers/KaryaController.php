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

        Response::ok(self::rapikan($stmt->fetch()));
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
}