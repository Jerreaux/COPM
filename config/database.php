<?php
declare(strict_types=1);

/**
 * Koneksi PDO PostgreSQL untuk Web COPM.
 * Error koneksi dicatat ke log server, tidak pernah ditampilkan ke pengguna.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configFile = __DIR__ . '/config.php';
    if (!is_file($configFile)) {
        error_log('[COPM] config/config.php tidak ditemukan.');
        http_response_code(500);
        exit('Konfigurasi database belum tersedia. Salin config/config.example.php menjadi config/config.php.');
    }

    $c = require $configFile;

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
