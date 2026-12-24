<?php
declare(strict_types=1);
/*
 * POST api/pesanan.php -> mencatat pesanan sebelum pembeli diarahkan ke WhatsApp.
 * Harga dan berat dihitung ulang di server dari database; angka dari browser tidak dipercaya.
 * Balasan: kode pesanan berurutan (AM-yymmdd-0001) dan rincian yang dipakai untuk teks WhatsApp.
 */
require __DIR__ . '/inti.php';
require __DIR__ . '/keranjang.php';

header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonKeluar(405, ['error' => 'metode']);

// Hanya dari situs sendiri; alamat dengan dan tanpa "www." dianggap sama.
$tanpaWww = fn(string $u) => preg_replace('#^(https?://)www\.#i', '$1', rtrim($u, '/'));
$izin = $tanpaWww((string)(konfig()['ALLOWED_ORIGIN'] ?? ''));
if ($izin === '' || $tanpaWww((string)($_SERVER['HTTP_ORIGIN'] ?? '')) !== $izin) jsonKeluar(403, ['error' => 'asal tidak diizinkan']);

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 30000), true);
if (!is_array($in)) jsonKeluar(400, ['error' => 'format']);

$teks = function (string $kunci, int $maks, array $sumber) {
    $t = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)($sumber[$kunci] ?? '')) ?? '');
    return mb_substr($t, 0, $maks);
};
$penerima = (array)($in['penerima'] ?? []);
$data = [
    'nama' => $teks('nama', 120, $penerima),
    'telepon' => preg_replace('/[\s-]/', '', $teks('telepon', 20, $penerima)),
    'alamat' => $teks('alamat', 500, $penerima),
    'kecamatan' => $teks('kecamatan', 100, $penerima),
    'kota' => $teks('kota', 100, $penerima),
    'pos' => $teks('pos', 5, $penerima),
    'kurir' => $teks('kurir', 40, $in),
    'catatan' => $teks('catatan', 500, $in),
    'invoice' => !empty($in['invoice']),
    'namaInvoice' => $teks('namaInvoice', 150, $in),
    'voucher' => strtoupper($teks('voucher', 40, $in)),
];
$salah = [];
if ($data['nama'] === '') $salah[] = 'nama';
if (!preg_match('/^(\+?62|0)8\d{7,12}$/', $data['telepon'])) $salah[] = 'telepon';
if ($data['alamat'] === '') $salah[] = 'alamat';
if ($data['kecamatan'] === '') $salah[] = 'kecamatan';
if ($data['kota'] === '') $salah[] = 'kota';
if (!preg_match('/^\d{5}$/', $data['pos'])) $salah[] = 'pos';
if ($data['kurir'] === '') $salah[] = 'kurir';
if ($data['invoice'] && $data['namaInvoice'] === '') $salah[] = 'namaInvoice';
$baris = array_values(array_filter((array)($in['item'] ?? []), 'is_array'));
if (!$baris || count($baris) > 30) $salah[] = 'item';
if ($salah) jsonKeluar(422, ['error' => 'data belum lengkap', 'kolom' => $salah]);

try {
    $pdo = db();
    $ip = hashIp();
    if (!bolehLagi("pesan10_$ip", 600, 10) || !bolehLagi("pesanhari_$ip", 86400, 30) || !bolehLagi('pesan_global', 86400, 1000)) {
        jsonKeluar(429, ['error' => 'terlalu banyak pesanan, coba lagi nanti']);
    }

    [$item, $subtotal, $totalBerat] = hitungKeranjang($baris);

    /* Ongkir Biteship yang dipilih pembeli: harus kutipan dari server untuk kode pos dan berat yang sama, paling lama 2 jam. */
    $ongkir = null; $kurirKode = ''; $layananKode = ''; $catatanAdmin = null;
    $kutip = preg_replace('/[^a-f0-9]/', '', (string)($in['kutip'] ?? ''));
    if ($kutip !== '') {
        $q = $pdo->prepare('SELECT * FROM ongkir_kutip WHERE id = ? AND waktu > ?');
        $q->execute([$kutip, time() - 7200]);
        $k = $q->fetch();
        if (!$k || $k['kode_pos'] !== $data['pos'] || (int)$k['berat_gram'] !== (int)$totalBerat) {
            jsonKeluar(409, ['error' => 'ongkir berubah', 'ongkir' => 'ulang']);
        }
        $ongkir = (int)$k['harga']; $kurirKode = $k['kurir_kode']; $layananKode = $k['layanan_kode'];
        [$labelKurir, $titikKutip] = array_pad(explode('|', (string)$k['label'], 2), 2, '');
        $data['kurir'] = mb_substr($labelKurir, 0, 40);
        /* kurir instan: titik pin pembeli dari kutipan disimpan untuk pickup (admin bisa membetulkannya di catatan admin) */
        if ($titikKutip !== '' && titikPeta($titikKutip)) $catatanAdmin = 'Titik peta pembeli: ' . $titikKutip;
    }

    $pdo->beginTransaction();
    $hari = date('Y-m-d');
    $pdo->prepare('INSERT INTO nomor_urut (tanggal, terakhir) VALUES (?, LAST_INSERT_ID(1))
                   ON DUPLICATE KEY UPDATE terakhir = LAST_INSERT_ID(terakhir + 1)')->execute([$hari]);
    $urut = (int)$pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    $kode = 'AM-' . date('ymd') . '-' . str_pad((string)$urut, 4, '0', STR_PAD_LEFT);

    $pdo->prepare('INSERT INTO pesanan (kode, nama_penerima, telepon, alamat, kecamatan, kota, kode_pos, kurir, kurir_kode, layanan_kode,
                   catatan, perlu_invoice, nama_invoice, kode_voucher, subtotal, ongkir, total_berat_gram, ip_hash, catatan_admin, dibuat)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$kode, $data['nama'], $data['telepon'], $data['alamat'], $data['kecamatan'], $data['kota'], $data['pos'],
                   $data['kurir'], $kurirKode, $layananKode, $data['catatan'], $data['invoice'] ? 1 : 0,
                   $data['invoice'] ? $data['namaInvoice'] : '', $data['voucher'], $subtotal, $ongkir, $totalBerat, $ip, $catatanAdmin]);
    $idPesanan = (int)$pdo->lastInsertId();
    $simpanItem = $pdo->prepare('INSERT INTO pesanan_item (pesanan_id, produk_id, nama_produk, varian, harga, qty, berat_gram) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($item as $i) $simpanItem->execute([$idPesanan, $i['id'], $i['nama'], $i['varian'], $i['harga'], $i['qty'], $i['berat']]);
    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('api/pesanan.php: ' . $e->getMessage());
    jsonKeluar(503, ['error' => 'pesanan belum bisa dicatat']);
}

jsonKeluar(201, [
    'kode' => $kode,
    'subtotal' => $subtotal,
    'ongkir' => $ongkir,
    'kurir' => $data['kurir'],
    'item' => array_map(fn($i) => ['id' => $i['id'], 'nama' => $i['nama'], 'varian' => $i['varian'], 'harga' => $i['harga'], 'qty' => $i['qty']], $item),
]);
