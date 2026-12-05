<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/csrf.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $secure,
    ]);
    session_start();
}

const ROLE_LABELS = [
    'admin'   => 'Admin Divisi Kreatif',
    'anggota' => 'Anggota Kreatif',
    'peminta' => 'Divisi Peminta',
];

/** Platform internal: proyek tidak dipublikasikan. */
const INTERNAL_PLATFORM_ID = 'SM003';

/** Divisi peminta untuk akun internal (admin & anggota kreatif). */
const KREATIF_DIVISI_ID = 'DV005';

/**
 * Divisi peminta sebuah COPM berasal dari akun: akun PIC peminta memakai divisi
 * PIC-nya, sedangkan admin dan anggota kreatif selalu Divisi Kreatif.
 */
function requester_divisi_id(array $user): string
{
    if ($user['role'] === 'peminta' && !empty($user['pic_peminta_id'])) {
        $divisi = q(
            'SELECT divisi_id FROM users_peminta WHERE user_id = :id',
            ['id' => $user['pic_peminta_id']]
        )->fetchColumn();
        if ($divisi) {
            return (string) $divisi;
        }
    }
    return KREATIF_DIVISI_ID;
}

/**
 * PIC peminta untuk akun internal (admin & anggota kreatif): dibuat/dipakai
 * sesuai nama akun, dengan divisi Divisi Kreatif.
 */
function internal_pic_peminta_id(array $user): string
{
    $existing = q(
        'SELECT user_id FROM users_peminta WHERE user_id = :id',
        ['id' => $user['user_id']]
    )->fetchColumn();
    if (!$existing) {
        $byName = q(
            'SELECT pp.user_id FROM users_peminta pp JOIN users u ON u.user_id = pp.user_id WHERE u.nama = :nama LIMIT 1',
            ['nama' => $user['nama']]
        )->fetchColumn();
        if ($byName) {
            return (string) $byName;
        }
        q(
            'INSERT INTO users_peminta (user_id, divisi_id) VALUES (:id, :divisi)',
            ['id' => $user['user_id'], 'divisi' => KREATIF_DIVISI_ID]
        );
    } else {
        q(
            'UPDATE users_peminta SET divisi_id = :divisi WHERE user_id = :id',
            ['id' => $user['user_id'], 'divisi' => KREATIF_DIVISI_ID]
        );
    }
    return (string) $user['user_id'];
}

/** Status proyek yang masih berjalan (tab Aktif di Assign). */
const ACTIVE_STATUS_IDS = ['ST003', 'ST005'];
/** Status proyek yang sudah selesai (tab Historik). */
const HISTORY_STATUS_IDS = ['ST001', 'ST004'];

/** Escape output HTML. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Ambil user yang sedang login (di-cache per request). */
function current_user(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $cached = null;
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = q(
        'SELECT u.*,
                CASE WHEN EXISTS (SELECT 1 FROM users_anggota g WHERE g.user_id = u.user_id) THEN u.user_id END AS pic_kreatif_id,
                CASE WHEN EXISTS (SELECT 1 FROM users_peminta p WHERE p.user_id = u.user_id) THEN u.user_id END AS pic_peminta_id,
                pp.divisi_id AS pic_peminta_divisi,
                d.nama_divisi,
                CASE WHEN EXISTS (SELECT 1 FROM users_admin a WHERE a.user_id = u.user_id) THEN \'admin\'
                     WHEN EXISTS (SELECT 1 FROM users_anggota g WHERE g.user_id = u.user_id) THEN \'anggota\'
                     WHEN EXISTS (SELECT 1 FROM users_peminta p WHERE p.user_id = u.user_id) THEN \'peminta\'
                     ELSE NULL END AS role
           FROM ONLY users u
           LEFT JOIN users_peminta pp ON pp.user_id = u.user_id
           LEFT JOIN divisi_peminta d ON d.divisi_id = pp.divisi_id
          WHERE u.user_id = :id',
        ['id' => $_SESSION['user_id']]
    );
    $cached = $stmt->fetch() ?: null;
    if ($cached === null) {
        unset($_SESSION['user_id']);
    }
    return $cached;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('/login.php');
    }
    return $user;
}

/** Halaman 404 sederhana. */
function not_found(string $message = 'Data tidak ditemukan.'): void
{
    http_response_code(404);
    $pageTitle = 'Tidak ditemukan';
    require __DIR__ . '/header.php';
    echo '<div class="card"><h2>Tidak ditemukan</h2><p>' . e($message) . '</p><p><a class="btn" href="/index.php">Kembali ke Home</a></p></div>';
    require __DIR__ . '/footer.php';
    exit;
}

function forbidden(string $message = 'Anda tidak memiliki akses ke halaman ini.'): void
{
    http_response_code(403);
    $pageTitle = 'Akses ditolak';
    require __DIR__ . '/header.php';
    echo '<div class="card"><h2>Akses ditolak</h2><p>' . e($message) . '</p><p><a class="btn" href="/index.php">Kembali ke Home</a></p></div>';
    require __DIR__ . '/footer.php';
    exit;
}

/** Pastikan user punya salah satu role, kalau tidak 403. */
function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        forbidden();
    }
    return $user;
}

function role_label(?string $role): string
{
    return ROLE_LABELS[$role] ?? (string) $role;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

/**
 * Syarat visibilitas daftar proyek sesuai role.
 * Mengembalikan [string kondisi SQL, array parameter].
 */
function visibility_sql(array $user, string $alias = 'p'): array
{
    switch ($user['role']) {
        case 'admin':
            return ['TRUE', []];

        case 'peminta':
            return [
                "$alias.pic_divisi_peminta_id = :vis_picp",
                ['vis_picp' => $user['pic_peminta_id']],
            ];

        case 'anggota':
        default:
            $pic = $user['pic_kreatif_id'];
            if ($pic) {
                return [
                    "EXISTS (
                        SELECT 1 FROM proyek_unit pu
                         WHERE pu.project_id = $alias.project_id
                           AND pu.pic_kreatif_id = :vis_pic
                    )",
                    ['vis_pic' => $pic],
                ];
            }
            return ['FALSE', []];
    }
}

function can_view_project(array $user, array $project): bool
{
    switch ($user['role']) {
        case 'admin':
            return true;
        case 'peminta':
            return $project['pic_peminta_id'] === $user['pic_peminta_id'];
        case 'anggota':
        default:
            if (!$user['pic_kreatif_id']) {
                return false;
            }
            $stmt = q(
                'SELECT 1 FROM proyek_unit WHERE project_id = :pid AND pic_kreatif_id = :pic LIMIT 1',
                ['pid' => $project['project_id'], 'pic' => $user['pic_kreatif_id']]
            );
            return (bool) $stmt->fetchColumn();
    }
}

/** Apakah user boleh menyetujui COPM ini (satu tahap: peminta terkait atau admin). */
/**
 * Approval dua tahap hanya untuk COPM yang PIC pemintanya punya akun peminta.
 * Bila PIC peminta-nya admin (atau akun internal tanpa akun peminta), cukup 1 tahap.
 */
function needs_pic_approval(array $project): bool
{
    if (empty($project['pic_peminta_id'])) {
        return false;
    }
    return (bool) q(
        "SELECT 1 FROM users_peminta up
          JOIN users u ON u.user_id = up.user_id
          WHERE up.user_id = :uid
            AND NOT EXISTS (SELECT 1 FROM users_admin a WHERE a.user_id = u.user_id)
            AND NOT EXISTS (SELECT 1 FROM users_anggota g WHERE g.user_id = u.user_id)
          LIMIT 1",
        ['uid' => $project['pic_peminta_id']]
    )->fetchColumn();
}

function can_approve_copm(array $user, array $project): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    return $user['role'] === 'peminta'
        && $project['pic_peminta_id'] === $user['pic_peminta_id'];
}

/** Unit pada COPM ini yang dikerjakan seorang PIC (unit belum submit lebih dulu). */
function project_unit_for_pic(string $projectId, ?string $picId): ?array
{
    if (!$picId) {
        return null;
    }
    $stmt = q(
        'SELECT pu.unit_id, pu.work_order, uk.nama_unit,
                (SELECT MAX(work_order) FROM proyek_unit x WHERE x.project_id = pu.project_id) AS last_order
           FROM proyek_unit pu
           JOIN unit_khusbang uk ON uk.unit_id = pu.unit_id
           LEFT JOIN submisi_unit su ON su.project_id = pu.project_id AND su.unit_id = pu.unit_id
          WHERE pu.project_id = :pid AND pu.pic_kreatif_id = :pic
          ORDER BY (su.submisi_unit_id IS NULL) DESC, pu.work_order
          LIMIT 1',
        ['pid' => $projectId, 'pic' => $picId]
    );
    return $stmt->fetch() ?: null;
}

/** Hasil submit tiap unit pada satu COPM, di-index per unit_id. */
function project_unit_submissions(string $projectId): array
{
    $rows = q(
        'SELECT su.*, uk.nama_unit, u.nama AS submitter
           FROM submisi_unit su
           JOIN unit_khusbang uk ON uk.unit_id = su.unit_id
           JOIN ONLY users u ON u.user_id = su.submitted_by
          WHERE su.project_id = :id
          ORDER BY su.work_order',
        ['id' => $projectId]
    )->fetchAll();
    $result = [];
    foreach ($rows as $row) {
        $result[$row['unit_id']] = $row;
    }
    return $result;
}

/** Unit dengan urutan lebih kecil yang belum submit (submit harus berurutan). */
function pending_previous_units(string $projectId, int $workOrder): array
{
    return q(
        'SELECT pu.unit_id, pu.work_order, uk.nama_unit
           FROM proyek_unit pu
           JOIN unit_khusbang uk ON uk.unit_id = pu.unit_id
           LEFT JOIN submisi_unit su ON su.project_id = pu.project_id AND su.unit_id = pu.unit_id
          WHERE pu.project_id = :pid AND pu.work_order < :wo AND su.submisi_unit_id IS NULL
          ORDER BY pu.work_order',
        ['pid' => $projectId, 'wo' => $workOrder]
    )->fetchAll();
}

function status_badge(string $statusId, string $statusName): string
{
    $class = [
        'ST001' => 'badge done',
        'ST002' => 'badge new',
        'ST003' => 'badge progress',
        'ST004' => 'badge skipped',
        'ST005' => 'badge rejected',
        'ST006' => 'badge review',
    ][$statusId] ?? 'badge';
    return '<span class="' . $class . '">' . e($statusName) . '</span>';
}

/** Label platform; SM003 ditampilkan sebagai Internal. */
function platform_label(array $row): string
{
    if (($row['social_media_id'] ?? '') === INTERNAL_PLATFORM_ID) {
        return 'Internal';
    }
    return (string) ($row['nama_social_media'] ?? '');
}

/** Nomor project berikutnya (dipanggil di dalam transaksi). */
function next_project_number(PDO $pdo): int
{
    $pdo->exec('SELECT pg_advisory_xact_lock(918273)');
    $row = $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(project_id FROM 2) AS INTEGER)), 0) + 1 AS next
           FROM proyek WHERE project_id ~ '^P[0-9]+$'"
    )->fetch();
    return (int) $row['next'];
}

function is_url(?string $value): bool
{
    return $value !== null && $value !== '' && filter_var($value, FILTER_VALIDATE_URL) !== false;
}

function find_project(string $projectId): ?array
{
    $stmt = q(
        'SELECT p.*, st.nama_status, d.nama_divisi,
                p.pic_divisi_peminta_id AS pic_peminta_id,
                p.pic_kreatif_id,
                upu.nama AS pic_peminta,
                kcu.nama AS pic_kreatif,
                jc.nama_jenis, sd.nama_subdivisi
           FROM proyek p
           JOIN status_proyek st ON st.status_id = p.status_id
           JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
           LEFT JOIN users upu ON upu.user_id = p.pic_divisi_peminta_id
           LEFT JOIN users kcu ON kcu.user_id = p.pic_kreatif_id
           LEFT JOIN jenis_content jc ON jc.jenis_content_id = p.jenis_content_id
           LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
          WHERE p.project_id = :id',
        ['id' => $projectId]
    );
    return $stmt->fetch() ?: null;
}

/**
 * Jenis konten yang dipilih pada satu COPM beserta subdivisinya.
 * Fallback ke jenis utama untuk data lama yang belum punya baris proyek_jenis.
 */
function project_jenis(string $projectId): array
{
    return q(
        'SELECT pj.jenis_content_id, jc.nama_jenis, jc.subdivisi_id, sd.nama_subdivisi
           FROM proyek_jenis pj
           JOIN jenis_content jc ON jc.jenis_content_id = pj.jenis_content_id
           JOIN subdivisi sd ON sd.subdivisi_id = jc.subdivisi_id
          WHERE pj.project_id = :id
          ORDER BY pj.jenis_content_id',
        ['id' => $projectId]
    )->fetchAll();
}

function project_units(string $projectId): array
{
    return q(
        'SELECT pu.*, uk.nama_unit, pu.pic_kreatif_id, ku.nama AS nama_pic
           FROM proyek_unit pu
           JOIN unit_khusbang uk ON uk.unit_id = pu.unit_id
           LEFT JOIN users ku ON ku.user_id = pu.pic_kreatif_id
          WHERE pu.project_id = :id
          ORDER BY pu.work_order, pu.unit_id',
        ['id' => $projectId]
    )->fetchAll();
}

function project_platforms(string $projectId): array
{
    return q(
        'SELECT pp.*, sm.nama_social_media
           FROM proyek_platform pp
           JOIN social_media sm ON sm.social_media_id = pp.social_media_id
          WHERE pp.project_id = :id
          ORDER BY sm.social_media_id',
        ['id' => $projectId]
    )->fetchAll();
}

/** Daftar submisi terbaru lebih dulu, lengkap dengan keputusan satu tahap. */
function project_submissions(string $projectId): array
{
    return q(
        'SELECT s.*, u.nama AS submitter, a.nama AS approver, aa.nama AS admin_approver
           FROM submisi s
           JOIN ONLY users u ON u.user_id = s.submitted_by
           LEFT JOIN ONLY users a ON a.user_id = s.approver_id
           LEFT JOIN ONLY users aa ON aa.user_id = s.admin_id
          WHERE s.project_id = :id
          ORDER BY s.versi DESC',
        ['id' => $projectId]
    )->fetchAll();
}

/** Admin menerima/menolak COPM yang masih Pending; baru setelah di-accept COPM masuk Manage. */
function can_accept_copm(array $user, array $project): bool
{
    return $user['role'] === 'admin' && $project['status_id'] === 'ST002';
}

/** COPM hanya boleh diubah/dihapus pembuatnya (atau admin) selama masih Pending. */
function can_edit_copm(array $user, array $project): bool
{
    return ($user['role'] === 'admin' || $project['pic_peminta_id'] === $user['user_id'])
        && $project['status_id'] === 'ST002';
}

/**
 * Validasi input form COPM (create & edit).
 * Mengembalikan [nilai bersih, daftar error].
 */
function validate_copm_input(array $input): array
{
    $mode = (string) ($input['platform_mode'] ?? 'publikasi');
    $values = [
        'nama_proyek'      => trim((string) ($input['nama_proyek'] ?? '')),
        'deadline'         => trim((string) ($input['deadline'] ?? '')),
        'brief_copm'         => trim((string) ($input['brief_copm'] ?? '')),
        'jenis_content_ids' => array_values(array_unique(array_filter(
            (array) ($input['jenis_content_ids'] ?? []),
            'is_string'
        ))),
        'keterangan'       => trim((string) ($input['keterangan'] ?? '')),
        'platform_mode'    => in_array($mode, ['internal', 'publikasi'], true) ? $mode : 'publikasi',
        'platforms'        => array_values(array_filter((array) ($input['platforms'] ?? []), 'is_string')),
        'publish_date'     => trim((string) ($input['publish_date'] ?? '')),
        'publish_time'     => trim((string) ($input['publish_time'] ?? '')),
    ];
    $errors = [];

    if ($values['nama_proyek'] === '') {
        $errors[] = 'Nama proyek wajib diisi.';
    } elseif (mb_strlen($values['nama_proyek']) > 250) {
        $errors[] = 'Nama proyek maksimal 250 karakter.';
    }
    if (!$values['jenis_content_ids']) {
        $errors[] = 'Pilih minimal satu jenis konten.';
    }
    if ($values['deadline'] === '') {
        $errors[] = 'Deadline wajib diisi.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $values['deadline'])) {
        $errors[] = 'Format deadline tidak valid.';
    } elseif ($values['deadline'] < date('Y-m-d')) {
        $errors[] = 'Deadline tidak boleh sebelum tanggal pengajuan.';
    }
    if ($values['brief_copm'] !== '' && !is_url($values['brief_copm'])) {
        $errors[] = 'Link PDF COPM harus berupa URL yang valid.';
    }
    if (mb_strlen($values['brief_copm']) > 250) {
        $errors[] = 'Link PDF COPM maksimal 250 karakter.';
    }
    if (mb_strlen($values['keterangan']) > 2000) {
        $errors[] = 'Keterangan maksimal 2000 karakter.';
    }

    if ($values['platform_mode'] === 'internal') {
        $values['platforms'] = [INTERNAL_PLATFORM_ID];
        $values['publish_date'] = '';
        $values['publish_time'] = '';
    } elseif (!$values['platforms']) {
        $errors[] = 'Pilih minimal satu sosial media untuk proyek yang dipublikasikan.';
    }

    if ($values['publish_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $values['publish_date'])) {
        $errors[] = 'Tanggal publikasi tidak valid.';
    }
    if ($values['publish_time'] !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $values['publish_time'])) {
        $errors[] = 'Jam publikasi tidak valid.';
    }
    if ($values['publish_time'] !== '' && $values['publish_date'] === '') {
        $errors[] = 'Jam publikasi hanya boleh diisi bila tanggal publikasi diisi.';
    }

    return [$values, $errors];
}

/** Daftar platform yang dipilih sebagai array social_media_id. */
function project_platform_ids(string $projectId): array
{
    return array_column(project_platforms($projectId), 'social_media_id');
}
