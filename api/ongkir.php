<?php
declare(strict_types=1);
/*
 * Ongkir otomatis lewat Biteship.
 *   GET  api/ongkir.php            -> {"aktif": true/false}; false = ongkir dikonfirmasi penjual lewat WhatsApp
 *   POST api/ongkir.php {pos, item} -> daftar layanan kurir dengan harga, dihitung dari berat barang di database
 * Setiap harga disimpan sebagai "kutipan" di server; saat pesanan dicatat, api/pesanan.php hanya menerima kutipan ini,
 * jadi harga ongkir tidak bisa diubah dari browser.
 */
require __DIR__ . '/inti.php';
require __DIR__ . '/keranjang.php';

header('Cache-Control: no-store');
$metode = $_SERVER['REQUEST_METHOD'] ?? '';
if ($metode === 'GET') jsonKeluar(200, ['aktif' => biteshipAktif()]);
if ($metode !== 'POST') jsonKeluar(405, ['error' => 'metode']);
if (!biteshipAktif()) jsonKeluar(503, ['error' => 'ongkir otomatis belum aktif']);

$tanpaWww = fn(string $u) => preg_replace('#^(https?://)www\.#i', '$1', rtrim($u, '/'));
$izin = $tanpaWww((string)(konfig()['ALLOWED_ORIGIN'] ?? ''));
if ($izin === '' || $tanpaWww((string)($_SERVER['HTTP_ORIGIN'] ?? '')) !== $izin) jsonKeluar(403, ['error' => 'asal tidak diizinkan']);

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) jsonKeluar(400, ['error' => 'format']);
$pos = (string)($in['pos'] ?? '');
$baris = array_values(array_filter((array)($in['item'] ?? []), 'is_array'));
if (!preg_match('/^\d{5}$/', $pos)) jsonKeluar(422, ['error' => 'kode pos 5 angka']);
if (!$baris || count($baris) > 30) jsonKeluar(422, ['error' => 'keranjang kosong']);

try {
    $pdo = db();
    $ip = hashIp();
    if (!bolehLagi("ongkir10_$ip", 600, 20) || !bolehLagi('ongkir_global', 86400, 2000)) {
        jsonKeluar(429, ['error' => 'terlalu sering, coba lagi nanti']);
    }
    [$item, $subtotal, $totalBerat] = hitungKeranjang($baris);
    if ($totalBerat === null || $totalBerat < 1) jsonKeluar(422, ['error' => 'berat belum lengkap', 'manual' => true]);

    $set = pengaturan();
    $asal = (string)($set['gudang_kode_pos'] ?? '');
    if (!preg_match('/^\d{5}$/', $asal)) jsonKeluar(503, ['error' => 'alamat gudang belum lengkap', 'manual' => true]);
    $kurir = preg_replace('/[^a-z0-9,_-]/', '', strtolower((string)(konfig()['BITESHIP_KURIR'] ?? 'jne,jnt,sicepat,anteraja,pos,tiki')));

    [$kode, $hasil] = biteship('POST', '/v1/rates/couriers', [
        'origin_postal_code' => (int)$asal,
        'destination_postal_code' => (int)$pos,
        'couriers' => $kurir,
        'items' => [['name' => 'Paket ' . mb_substr((string)$item[0]['nama'], 0, 60), 'value' => max(1, $subtotal), 'quantity' => 1, 'weight' => $totalBerat]],
    ]);
    if ($kode !== 200 || empty($hasil['success'])) {
        error_log('api/ongkir.php: Biteship ' . $kode . ' ' . (string)($hasil['error'] ?? ''));
        jsonKeluar(502, ['error' => 'ongkir belum bisa dihitung', 'manual' => true]);
    }

    $pdo->prepare('DELETE FROM ongkir_kutip WHERE waktu < ?')->execute([time() - 86400]);
    $simpan = $pdo->prepare('INSERT INTO ongkir_kutip (id, kode_pos, berat_gram, kurir_kode, layanan_kode, label, harga, waktu) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $daftar = [];
    foreach ((array)($hasil['pricing'] ?? []) as $h) {
        $kk = mb_substr((string)($h['courier_code'] ?? ''), 0, 30);
        $lk = mb_substr((string)($h['courier_service_code'] ?? ''), 0, 30);
        $harga = (int)($h['price'] ?? 0);
        if ($kk === '' || $lk === '' || $harga < 1) continue;
        $label = mb_substr(trim((string)($h['courier_name'] ?? $kk) . ' ' . (string)($h['courier_service_name'] ?? $lk)), 0, 40);
        $id = bin2hex(random_bytes(16));
        $simpan->execute([$id, $pos, $totalBerat, $kk, $lk, $label, $harga, time()]);
        $daftar[] = ['kutip' => $id, 'label' => $label, 'harga' => $harga, 'durasi' => mb_substr(str_ireplace(['days', 'day', 'hours', 'hour'], ['hari', 'hari', 'jam', 'jam'], (string)($h['duration'] ?? '')), 0, 40)];
    }
    usort($daftar, fn($a, $b) => $a['harga'] <=> $b['harga']);
} catch (Throwable $e) {
    error_log('api/ongkir.php: ' . $e->getMessage());
    jsonKeluar(503, ['error' => 'ongkir belum bisa dihitung', 'manual' => true]);
}
if (!$daftar) jsonKeluar(404, ['error' => 'tidak ada kurir ke kode pos ini', 'manual' => true]);
jsonKeluar(200, ['berat' => $totalBerat, 'layanan' => array_slice($daftar, 0, 12)]);
