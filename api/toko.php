<?php
declare(strict_types=1);
// Info toko untuk etalase: rekening tujuan transfer (diisi di /admin, menu Gudang & rekening).
require __DIR__ . '/inti.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$rekening = [];
try {
    $s = pengaturan();
    $bank = trim($s['rekening_bank'] ?? '');
    $no = trim($s['rekening_nomor'] ?? '');
    $nama = trim($s['rekening_atas_nama'] ?? '');
    if ($bank !== '' && preg_match('/^\d{6,20}$/', $no) && $nama !== '') $rekening[] = ['bank' => $bank, 'noRek' => $no, 'atasNama' => $nama];
} catch (Throwable $e) {
    $rekening = [];
}
echo json_encode(['rekening' => $rekening], JSON_UNESCAPED_UNICODE);
