<?php
declare(strict_types=1);

/**
 * Koneksi PDO PostgreSQL untuk Web COPM.
 * Kredensial dibaca dari environment variable (DB_HOST, DB_PORT, DB_NAME, DB_USER,
 * DB_PASSWORD) agar aman di container; bila kosong, dipakai config/config.php.
 * Error koneksi dicatat ke log server, tidak pernah ditampilkan ke pengguna.
 */
function db_config(): array
{
    static $conf = null;
    if (is_array($conf)) {
        return $conf;
    }

    $configFile = __DIR__ . '/config.php';
    $file = is_file($configFile) ? (array) require $configFile : [];

    $env = static function (string $key, $default = null) {
        $value = getenv($key);
        return ($value === false || $value === '') ? $default : $value;
    };

    $conf = [
        'host'     => (string) $env('DB_HOST', $file['host'] ?? '127.0.0.1'),
        'port'     => (string) $env('DB_PORT', $file['port'] ?? '5432'),
        'dbname'   => (string) $env('DB_NAME', $file['dbname'] ?? 'copm'),
        'user'     => (string) $env('DB_USER', $file['user'] ?? 'postgres'),
        'password' => (string) $env('DB_PASSWORD', $file['password'] ?? ''),
    ];

    return $conf;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = db_config();
    if ($c['host'] === '' || $c['dbname'] === '') {
        error_log('[COPM] Konfigurasi database belum tersedia.');
        http_response_code(500);
        exit('Konfigurasi database belum tersedia. Isi environment variable DB_* atau config/config.php.');
    }

    try {
        $pdo = new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$c['dbname']}",
            $c['user'],
            $c['password'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        $pdo->exec('SET search_path TO kreatif');
        $pdo->exec("SET timezone TO 'Asia/Jakarta'");
    } catch (PDOException $e) {
        error_log('[COPM] Koneksi database gagal: ' . $e->getMessage());
        http_response_code(500);
        exit('Koneksi database gagal. Hubungi pengelola sistem.');
    }

    return $pdo;
}

/**
 * Jalankan query dengan parameter dan kembalikan statement-nya.
 */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
