<?php
declare(strict_types=1);
/* Bagian bersama halaman admin: sesi login, token CSRF, kerangka halaman. Hanya di-include. */
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

require __DIR__ . '/../api/inti.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('am_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

const STATUS = [
    'baru' => 'Baru masuk',
    'menunggu_bayar' => 'Menunggu bayar',
    'dibayar' => 'Sudah dibayar',
    'dikemas' => 'Dikemas',
    'dikirim' => 'Dikirim',
    'selesai' => 'Selesai',
    'batal' => 'Batal',
];
const KATEGORI = ['Stetoskop', 'Alat ukur', 'Lab & reagen', 'Alat bantu', 'P3K & luka', 'Lainnya'];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n): string { return 'Rp' . number_format((int)$n, 0, ',', '.'); }
function sudahMasuk(): bool { return !empty($_SESSION['admin']) && ($_SESSION['habis'] ?? 0) > time(); }

function wajibMasuk(): void {
    if (!sudahMasuk()) { header('Location: masuk.php'); exit; }
    $_SESSION['habis'] = time() + 2 * 3600;
}

function tokenCsrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function kolomCsrf(): string { return '<input type="hidden" name="csrf" value="' . e(tokenCsrf()) . '">'; }
function cekCsrf(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals(tokenCsrf(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

function pesanKilat(?string $teks = null): string {
    if ($teks !== null) { $_SESSION['kilat'] = $teks; return ''; }
    $t = $_SESSION['kilat'] ?? '';
    unset($_SESSION['kilat']);
    return $t !== '' ? '<p class="kilat">' . e($t) . '</p>' : '';
}

/* angka dari kolom formulir: "1.400.000" -> 1400000; kosong -> null */
function angkaAtauNull($v): ?int {
    $t = preg_replace('/\D/', '', (string)$v);
    return $t === '' ? null : (int)$t;
}
function desimalAtauNull($v): ?float {
    $t = str_replace(',', '.', trim((string)$v));
    return is_numeric($t) ? round((float)$t, 1) : null;
}

function kepala(string $judul, string $aktif = ''): void {
    $menu = ['index.php' => 'Pesanan', 'produk.php' => 'Barang', 'impor-berat.php' => 'Impor berat', 'pengaturan.php' => 'Gudang & rekening'];
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . e($judul) . ' · Admin Aneka Medica</title>'
        . '<link rel="stylesheet" href="gaya.css"></head><body><header class="atas"><a class="merek" href="index.php">Aneka Medica · admin</a><nav>';
    foreach ($menu as $href => $nama) echo '<a href="' . $href . '"' . ($aktif === $href ? ' class="aktif"' : '') . '>' . $nama . '</a>';
    echo '<a href="keluar.php">Keluar</a></nav></header><main><h1>' . e($judul) . '</h1>' . pesanKilat();
}
function kaki(): void { echo '</main></body></html>'; }
