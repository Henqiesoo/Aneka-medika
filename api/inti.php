<?php
declare(strict_types=1);
/*
 * Fungsi bersama untuk api/*.php dan admin/*.php: membaca secrets/config.php (di luar public_html),
 * koneksi MySQL, dan pembatas jumlah percobaan. File ini hanya di-include, tidak dibuka langsung.
 */
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

date_default_timezone_set('Asia/Jakarta');

function konfig(): array {
    static $cfg = null;
    if ($cfg === null) {
        $f = __DIR__ . '/../../secrets/config.php';
        $cfg = is_file($f) ? (array)(require $f) : [];
    }
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = konfig();
    if (empty($c['DB_NAME']) || empty($c['DB_USER'])) throw new RuntimeException('database belum dikonfigurasi');
    $dsn = 'mysql:host=' . ($c['DB_HOST'] ?? 'localhost') . ';dbname=' . $c['DB_NAME'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, (string)$c['DB_USER'], (string)($c['DB_PASS'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}

function hashIp(): string {
    return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (konfig()['ALLOWED_ORIGIN'] ?? 'aneka'));
}

/* true = masih boleh (dan percobaan ini dicatat); false = sudah melewati batas dalam jendela waktu. */
function bolehLagi(string $kunci, int $jendelaDetik, int $maks): bool {
    $pdo = db();
    $sekarang = time();
    $pdo->prepare('DELETE FROM batas_akses WHERE kunci = ? AND waktu < ?')->execute([$kunci, $sekarang - $jendelaDetik]);
    $q = $pdo->prepare('SELECT COUNT(*) FROM batas_akses WHERE kunci = ?');
    $q->execute([$kunci]);
    if ((int)$q->fetchColumn() >= $maks) return false;
    $pdo->prepare('INSERT INTO batas_akses (kunci, waktu) VALUES (?, ?)')->execute([$kunci, $sekarang]);
    return true;
}

function pengaturan(): array {
    $hasil = [];
    foreach (db()->query('SELECT kunci, nilai FROM pengaturan') as $r) $hasil[$r['kunci']] = (string)$r['nilai'];
    return $hasil;
}

function jsonKeluar(int $kode, array $isi): void {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
