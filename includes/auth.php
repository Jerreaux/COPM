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
    'anggota'        => 'Anggota Sub Divisi',
    'ketua_subdiv'   => 'Ketua Sub Divisi',
    'ketua_kreatif'  => 'Ketua Divisi Kreatif',
    'divisi_peminta' => 'Divisi Peminta',
    'wakorum'        => 'Wakil Koordinator Umum',
    'korum'          => 'Koordinator Umum',
];

const STEP_ROLES = [
    1 => 'ketua_subdiv',
    2 => 'ketua_kreatif',
    3 => 'divisi_peminta',
    4 => 'wakorum',
    5 => 'korum',
];

const STEP_LABELS = [
    1 => 'Ketua Sub Divisi',
    2 => 'Ketua Divisi Kreatif',
    3 => 'Divisi Peminta',
    4 => 'Wakil Koordinator Umum',
    5 => 'Koordinator Umum',
];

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
        'SELECT u.*, d.nama_divisi, s.nama_subdivisi, un.nama_unit
           FROM users u
           LEFT JOIN divisi_peminta d ON d.divisi_id = u.divisi_id
           LEFT JOIN subdivisi s      ON s.subdivisi_id = u.subdivisi_id
           LEFT JOIN unit_khusbang un ON un.unit_id = u.unit_id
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
        case 'ketua_kreatif':
        case 'wakorum':
        case 'korum':
            return ['TRUE', []];

        case 'ketua_subdiv':
            return [
                "($alias.subdivisi_id IS NULL OR $alias.subdivisi_id = :vis_sd)",
                ['vis_sd' => $user['subdivisi_id']],
            ];

        case 'divisi_peminta':
            return [
                "$alias.divisi_id = :vis_div",
                ['vis_div' => $user['divisi_id']],
            ];

        case 'anggota':
        default:
            $pic = $user['pic_kreatif_id'];
            if ($pic) {
                return [
                    "($alias.created_by = :vis_uid OR EXISTS (
                        SELECT 1 FROM proyek_unit pu
                         WHERE pu.project_id = $alias.project_id
                           AND pu.pic_kreatif_id = :vis_pic
                    ))",
                    ['vis_uid' => $user['user_id'], 'vis_pic' => $pic],
                ];
            }
            return ["$alias.created_by = :vis_uid", ['vis_uid' => $user['user_id']]];
    }
}

function can_view_project(array $user, array $project): bool
{
    switch ($user['role']) {
        case 'ketua_kreatif':
        case 'wakorum':
        case 'korum':
            return true;
        case 'ketua_subdiv':
            return $project['subdivisi_id'] === null || $project['subdivisi_id'] === $user['subdivisi_id'];
        case 'divisi_peminta':
            return $project['divisi_id'] === $user['divisi_id'];
        case 'anggota':
        default:
            if ($project['created_by'] === $user['user_id']) {
                return true;
            }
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

/** Step approval yang menjadi tanggung jawab user untuk proyek tertentu, atau null. */
function approval_step_for_user(array $user, array $project): ?int
{
    switch ($user['role']) {
        case 'ketua_subdiv':
            return ($project['subdivisi_id'] !== null && $project['subdivisi_id'] === $user['subdivisi_id']) ? 1 : null;
        case 'ketua_kreatif':
            return 2;
        case 'divisi_peminta':
            return ($project['divisi_id'] === $user['divisi_id']) ? 3 : null;
        case 'wakorum':
            return 4;
        case 'korum':
            return 5;
        default:
            return null;
    }
}

/** Apakah user ini PIC pada unit dengan work_order tertinggi (unit terakhir)? */
function is_last_unit_pic(array $user, string $projectId): bool
{
    if (!$user['pic_kreatif_id']) {
        return false;
    }
    $stmt = q(
        'SELECT pic_kreatif_id, work_order FROM proyek_unit WHERE project_id = :pid ORDER BY work_order DESC NULLS LAST LIMIT 1',
        ['pid' => $projectId]
    );
    $last = $stmt->fetch();
    return $last && $last['pic_kreatif_id'] === $user['pic_kreatif_id'];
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
        'SELECT p.*, st.nama_status, d.nama_divisi, pp.nama_pic AS pic_peminta,
                pk.nama_pic AS pic_kreatif, jc.nama_jenis, sd.nama_subdivisi,
                cu.nama AS creator
           FROM proyek p
           JOIN status_proyek st ON st.status_id = p.status_id
           JOIN divisi_peminta d ON d.divisi_id = p.divisi_id
           LEFT JOIN pic_peminta pp ON pp.pic_peminta_id = p.pic_peminta_id
           LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = p.pic_kreatif_id
           LEFT JOIN jenis_content jc ON jc.jenis_content_id = p.jenis_content_id
           LEFT JOIN subdivisi sd ON sd.subdivisi_id = p.subdivisi_id
           LEFT JOIN users cu ON cu.user_id = p.created_by
          WHERE p.project_id = :id',
        ['id' => $projectId]
    );
    return $stmt->fetch() ?: null;
}

function project_units(string $projectId): array
{
    return q(
        'SELECT pu.*, uk.nama_unit, pk.nama_pic
           FROM proyek_unit pu
           JOIN unit_khusbang uk ON uk.unit_id = pu.unit_id
           LEFT JOIN pic_kreatif pk ON pk.pic_kreatif_id = pu.pic_kreatif_id
          WHERE pu.project_id = :id
          ORDER BY pu.work_order NULLS LAST, pu.unit_id',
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

/** Daftar submisi terbaru lebih dulu, masing-masing dengan riwayat approval. */
function project_submissions(string $projectId): array
{
    $rows = q(
        'SELECT s.*, u.nama AS submitter
           FROM submisi s
           JOIN users u ON u.user_id = s.submitted_by
          WHERE s.project_id = :id
          ORDER BY s.versi DESC',
        ['id' => $projectId]
    )->fetchAll();
    foreach ($rows as &$row) {
        $row['approvals'] = q(
            'SELECT a.*, u.nama AS approver
               FROM approval a
               JOIN users u ON u.user_id = a.approver_id
              WHERE a.submisi_id = :sid
              ORDER BY a.step',
            ['sid' => $row['submisi_id']]
        )->fetchAll();
    }
    return $rows;
}

/** COPM hanya boleh diubah/dihapus pembuatnya selama belum diambil sub divisi. */
function can_edit_copm(array $user, array $project): bool
{
    return $project['created_by'] === $user['user_id']
        && $project['status_id'] === 'ST002'
        && $project['subdivisi_id'] === null;
}

/**
 * Validasi input form COPM (create & edit).
 * Mengembalikan [nilai bersih, daftar error].
 */
function validate_copm_input(array $input): array
{
    $values = [
        'nama_proyek'     => trim((string) ($input['nama_proyek'] ?? '')),
        'divisi_id'       => trim((string) ($input['divisi_id'] ?? '')),
        'pic_peminta_id'  => trim((string) ($input['pic_peminta_id'] ?? '')),
        'deadline'        => trim((string) ($input['deadline'] ?? '')),
        'pdf_copm'        => trim((string) ($input['pdf_copm'] ?? '')),
        'jenis_content_id'=> trim((string) ($input['jenis_content_id'] ?? '')),
        'keterangan'      => trim((string) ($input['keterangan'] ?? '')),
        'platforms'       => array_values(array_filter((array) ($input['platforms'] ?? []), 'is_string')),
    ];
    $errors = [];

    if ($values['nama_proyek'] === '') {
        $errors[] = 'Nama proyek wajib diisi.';
    } elseif (mb_strlen($values['nama_proyek']) > 200) {
        $errors[] = 'Nama proyek maksimal 200 karakter.';
    }
    if ($values['divisi_id'] === '') {
        $errors[] = 'Divisi peminta wajib dipilih.';
    }
    if ($values['pic_peminta_id'] === '') {
        $errors[] = 'PIC peminta wajib dipilih.';
    }
    if ($values['deadline'] === '') {
        $errors[] = 'Deadline wajib diisi.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $values['deadline'])) {
        $errors[] = 'Format deadline tidak valid.';
    } elseif ($values['deadline'] < date('Y-m-d')) {
        $errors[] = 'Deadline tidak boleh sebelum tanggal pengajuan.';
    }
    if ($values['pdf_copm'] !== '' && !is_url($values['pdf_copm'])) {
        $errors[] = 'Link PDF COPM harus berupa URL yang valid.';
    }
    if (mb_strlen($values['pdf_copm']) > 250) {
        $errors[] = 'Link PDF COPM maksimal 250 karakter.';
    }

    return [$values, $errors];
}

/** Daftar platform yang dipilih sebagai array social_media_id. */
function project_platform_ids(string $projectId): array
{
    return array_column(project_platforms($projectId), 'social_media_id');
}
