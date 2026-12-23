<?php
declare(strict_types=1);

/**
 * Review karya oleh reviewer (SRS 3.10).
 *
 * Double blind (BR-13): respons controller ini tidak pernah memuat nama, NIM,
 * maupun universitas penulis. Reviewer hanya dapat melihat dan mereview karya
 * yang ditugaskan kepadanya (REQ-41).
 */
final class ReviewController
{
    private const STATUS = ['Menunggu', 'Disetujui', 'Ditolak'];

    /** Alasan penolakan minimal 10 karakter (REQ-40). */
    private const MIN_ALASAN = 10;

    /**
     * GET /review/karya?status=&q=
     * REQ-37: karya yang ditugaskan kepada reviewer, dikelompokkan per status beserta jumlahnya,
     * dan dapat dicari berdasarkan judul.
     *
     * Respons: { "jumlah": {"Menunggu": 2, "Disetujui": 1, "Ditolak": 0}, "karya": [...] }
     * jumlah dihitung dari hasil pencarian tanpa filter status, untuk label tab di aplikasi.
     */
    public static function index(): void
    {
        $pengguna = Auth::pengguna('reviewer');

        $status = trim((string) ($_GET['status'] ?? ''));
        if ($status !== '' && !in_array($status, self::STATUS, true)) {
            Response::error(422, 'Status harus Menunggu, Disetujui, atau Ditolak');
        }

        $where = 'k.reviewer_id = :reviewer';
        $params = ['reviewer' => $pengguna['id']];

        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND k.judul LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        $db = Database::get();

        // Jumlah per status (untuk label tab), sebelum filter status diterapkan.
        $stmt = $db->prepare("SELECT k.status, COUNT(*) AS jumlah FROM karya k WHERE $where GROUP BY k.status");
        $stmt->execute($params);
        $jumlah = array_fill_keys(self::STATUS, 0);
        foreach ($stmt->fetchAll() as $baris) {
            $jumlah[$baris['status']] = (int) $baris['jumlah'];
        }

        if ($status !== '') {
            $where .= ' AND k.status = :status';
            $params['status'] = $status;
        }

        // Kolom penulis sengaja tidak diambil (double blind).
        $stmt = $db->prepare(
            "SELECT k.id, k.judul, k.abstrak, k.tahun, k.status, k.alasan_penolakan,
                    k.kategori_id, kt.nama AS kategori, k.jenis_id, j.nama AS jenis,
                    k.created_at, k.updated_at
               FROM karya k
               JOIN kategori kt ON kt.id = k.kategori_id
               JOIN jenis_karya j ON j.id = k.jenis_id
              WHERE $where
              ORDER BY (k.status = 'Menunggu') DESC, k.updated_at DESC, k.id DESC"
        );
        $stmt->execute($params);

        $karya = array_map(static function (array $row): array {
            foreach (['id', 'tahun', 'kategori_id', 'jenis_id'] as $kolom) {
                $row[$kolom] = (int) $row[$kolom];
            }
            return $row;
        }, $stmt->fetchAll());

        Response::ok(['jumlah' => $jumlah, 'karya' => $karya]);
    }

    /**
     * PATCH /review/karya/{id}/status
     * Body JSON: {"status": "Disetujui"} atau {"status": "Ditolak", "alasan": "..."}
     *
     * REQ-39: Setujui mengubah status menjadi Disetujui dan menghapus alasan lama.
     * REQ-40: Tolak wajib disertai alasan minimal 10 karakter.
     * REQ-41: karya yang tidak ditugaskan kepada reviewer ini ditolak (403).
     */
    public static function ubahStatus(int $id): void
    {
        $pengguna = Auth::pengguna('reviewer');
        $data = Request::json();

        $status = Request::str($data, 'status');
        $alasan = Request::str($data, 'alasan');

        if (!in_array($status, ['Disetujui', 'Ditolak'], true)) {
            Response::error(422, 'Status harus Disetujui atau Ditolak');
        }
        if ($status === 'Ditolak' && mb_strlen($alasan) < self::MIN_ALASAN) {
            Response::error(422, 'Alasan penolakan minimal ' . self::MIN_ALASAN . ' karakter');
        }

        $db = Database::get();
        $stmt = $db->prepare('SELECT id, reviewer_id FROM karya WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $karya = $stmt->fetch();

        if ($karya === false) {
            Response::error(404, 'Karya tidak ditemukan');
        }
        if ((int) $karya['reviewer_id'] !== $pengguna['id']) {
            Response::error(403, 'Karya ini tidak ditugaskan kepada Anda');
        }

        $stmt = $db->prepare('UPDATE karya SET status = :status, alasan_penolakan = :alasan WHERE id = :id');
        $stmt->execute([
            'status' => $status,
            'alasan' => $status === 'Ditolak' ? $alasan : null,
            'id'     => $id,
        ]);

        Response::ok(
            ['id' => $id, 'status' => $status],
            $status === 'Disetujui' ? 'Karya disetujui' : 'Karya ditolak dan alasan dikirim ke penulis'
        );
    }
}