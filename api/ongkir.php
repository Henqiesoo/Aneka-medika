<?php
declare(strict_types=1);
/*
 * Ongkir otomatis lewat Biteship.
 *   GET  api/ongkir.php            -> {"aktif": true/false, "instan": true/false}; aktif false = ongkir dikonfirmasi penjual lewat WhatsApp;
 *                                     instan true = titik gudang sudah diisi, pin peta pembeli untuk Gojek ditampilkan
 *   POST api/ongkir.php {pos, item, titik?} -> daftar layanan kurir dengan harga, dihitung dari berat barang di database.
 *        titik = "lat,lng" dari pin peta pembeli (opsional); hanya dipakai untuk kurir instan seperti Gojek,
 *        yang dihitung Biteship dari titik gudang ke titik pembeli. Tanpa titik, pembeli tetap dapat kurir biasa.
 * Setiap harga disimpan sebagai "kutipan" di server; saat pesanan dicatat, api/pesanan.php hanya menerima kutipan ini,
 * jadi harga ongkir tidak bisa diubah dari browser.
 */
require __DIR__ . '/inti.php';
require __DIR__ . '/keranjang.php';

header('Cache-Control: no-store');
$metode = $_SERVER['REQUEST_METHOD'] ?? '';
if ($metode === 'GET') {
    /* instan = titik gudang sudah diisi di admin, jadi pembeli boleh memasang pin peta untuk Gojek */
    $instan = false;
    try { $instan = biteshipAktif() && titikPeta((string)(pengaturan()['gudang_koordinat'] ?? '')) !== null; } catch (Throwable $e) { $instan = false; }
    jsonKeluar(200, ['aktif' => biteshipAktif(), 'instan' => $instan]);
}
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
$titikPembeli = titikPeta(mb_substr((string)($in['titik'] ?? ''), 0, 60));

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
    $kurir = preg_replace('/[^a-z0-9,_-]/', '', strtolower((string)(konfig()['BITESHIP_KURIR'] ?? 'jne,jnt')));
    $kurirBiasa = implode(',', array_values(array_diff(array_filter(explode(',', $kurir)), KURIR_INSTAN))) ?: 'jne,jnt';
    $isiPaket = [['name' => 'Paket ' . mb_substr((string)$item[0]['nama'], 0, 60), 'value' => max(1, $subtotal), 'quantity' => 1, 'weight' => $totalBerat]];

    [$kode, $hasil] = biteship('POST', '/v1/rates/couriers', [
        'origin_postal_code' => (int)$asal,
        'destination_postal_code' => (int)$pos,
        'couriers' => $kurirBiasa,
        'items' => $isiPaket,
    ]);
    if ($kode !== 200 || empty($hasil['success'])) {
        error_log('api/ongkir.php: Biteship ' . $kode . ' ' . (string)($hasil['error'] ?? ''));
        jsonKeluar(502, ['error' => 'ongkir belum bisa dihitung', 'manual' => true]);
    }
    $semua = [];
    foreach ((array)($hasil['pricing'] ?? []) as $h) $semua[] = [$h, ''];

    /* Kurir instan (Gojek): butuh titik gudang (menu Gudang di admin) dan pin peta pembeli. Gagal di sini tidak membatalkan kurir biasa. */
    $titikGudang = titikPeta((string)($set['gudang_koordinat'] ?? ''));
    $instan = 'tidak_aktif';
    if ($titikGudang) {
        $instan = 'perlu_titik';
        if ($titikPembeli) {
            [$k2, $h2] = biteship('POST', '/v1/rates/couriers', [
                'origin_latitude' => $titikGudang[0], 'origin_longitude' => $titikGudang[1],
                'destination_latitude' => $titikPembeli[0], 'destination_longitude' => $titikPembeli[1],
                'couriers' => implode(',', KURIR_INSTAN),
                'items' => $isiPaket,
            ]);
            $instan = 'tidak_terjangkau';
            if ($k2 === 200 && !empty($h2['success'])) {
                foreach ((array)($h2['pricing'] ?? []) as $h) { $semua[] = [$h, $titikPembeli[0] . ',' . $titikPembeli[1]]; $instan = 'ada'; }
            } else {
                error_log('api/ongkir.php: Biteship instan ' . $k2 . ' ' . (string)($h2['error'] ?? ''));
            }
        }
    }

    $pdo->prepare('DELETE FROM ongkir_kutip WHERE waktu < ?')->execute([time() - 86400]);
    $simpan = $pdo->prepare('INSERT INTO ongkir_kutip (id, kode_pos, berat_gram, kurir_kode, layanan_kode, label, harga, waktu) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $daftar = [];
    foreach ($semua as [$h, $titikKutip]) {
        $kk = mb_substr((string)($h['courier_code'] ?? ''), 0, 30);
        $lk = mb_substr((string)($h['courier_service_code'] ?? ''), 0, 30);
        $harga = (int)($h['price'] ?? 0);
        if ($kk === '' || $lk === '' || $harga < 1) continue;
        $label = mb_substr(trim((string)($h['courier_name'] ?? $kk) . ' ' . (string)($h['courier_service_name'] ?? $lk)), 0, 40);
        $id = bin2hex(random_bytes(16));
        /* titik pembeli ikut disimpan di kutipan kurir instan ("Label|lat,lng"), supaya pickup memakai titik yang sama dengan harga ini */
        $simpan->execute([$id, $pos, $totalBerat, $kk, $lk, $titikKutip !== '' ? $label . '|' . $titikKutip : $label, $harga, time()]);
        $daftar[] = ['kutip' => $id, 'label' => $label, 'harga' => $harga, 'durasi' => mb_substr(str_ireplace(['days', 'day', 'hours', 'hour'], ['hari', 'hari', 'jam', 'jam'], (string)($h['duration'] ?? '')), 0, 40)];
    }
    usort($daftar, fn($a, $b) => $a['harga'] <=> $b['harga']);
} catch (Throwable $e) {
    error_log('api/ongkir.php: ' . $e->getMessage());
    jsonKeluar(503, ['error' => 'ongkir belum bisa dihitung', 'manual' => true]);
}
if (!$daftar) jsonKeluar(404, ['error' => 'tidak ada kurir ke kode pos ini', 'manual' => true]);
jsonKeluar(200, ['berat' => $totalBerat, 'layanan' => array_slice($daftar, 0, 12), 'instan' => $instan]);
