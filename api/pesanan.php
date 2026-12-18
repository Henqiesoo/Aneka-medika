<?php
declare(strict_types=1);
/*
 * POST api/pesanan.php -> mencatat pesanan sebelum pembeli diarahkan ke WhatsApp.
 * Harga dan berat dihitung ulang di server dari database; angka dari browser tidak dipercaya.
 * Balasan: kode pesanan berurutan (AM-yymmdd-0001) dan rincian yang dipakai untuk teks WhatsApp.
 */
require __DIR__ . '/inti.php';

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

    $ids = array_values(array_unique(array_map(fn($b) => (int)($b['id'] ?? 0), $baris)));
    $tanda = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("SELECT id, nama, harga, habis, aktif, berat_gram FROM produk WHERE id IN ($tanda)");
    $q->execute($ids);
    $produk = [];
    foreach ($q as $p) $produk[(int)$p['id']] = $p;
    $q = $pdo->prepare("SELECT produk_id, nama, harga, habis, berat_gram FROM produk_varian WHERE produk_id IN ($tanda)");
    $q->execute($ids);
    $varian = [];
    foreach ($q as $v) $varian[(int)$v['produk_id']][$v['nama']] = $v;

    $item = [];
    $gabung = [];
    foreach ($baris as $b) {
        $id = (int)($b['id'] ?? 0);
        $namaV = mb_substr(trim((string)($b['v'] ?? '')), 0, 150);
        $qty = (int)($b['qty'] ?? 0);
        $p = $produk[$id] ?? null;
        if (!$p || !$p['aktif'] || $qty < 1 || $qty > 99) jsonKeluar(422, ['error' => 'barang tidak tersedia', 'kode' => $id]);
        if ($p['habis']) jsonKeluar(409, ['error' => 'stok habis', 'kode' => $id]);
        $harga = (int)$p['harga'];
        $berat = $p['berat_gram'] === null ? null : (int)$p['berat_gram'];
        if (!empty($varian[$id])) {
            $v = $varian[$id][$namaV] ?? null;
            if (!$v) jsonKeluar(422, ['error' => 'varian tidak dikenal', 'kode' => $id]);
            if ($v['habis']) jsonKeluar(409, ['error' => 'varian habis', 'kode' => $id, 'varian' => $namaV]);
            if ($v['harga'] !== null) $harga = (int)$v['harga'];
            if ($v['berat_gram'] !== null) $berat = (int)$v['berat_gram'];
        } else {
            $namaV = '';
        }
        $kunci = $id . '|' . $namaV;
        if (isset($gabung[$kunci])) { $item[$gabung[$kunci]]['qty'] = min(99, $item[$gabung[$kunci]]['qty'] + $qty); continue; }
        $gabung[$kunci] = count($item);
        $item[] = ['id' => $id, 'nama' => $p['nama'], 'varian' => $namaV, 'harga' => $harga, 'qty' => $qty, 'berat' => $berat];
    }

    $subtotal = 0;
    $totalBerat = 0;
    foreach ($item as $i) {
        $subtotal += $i['harga'] * $i['qty'];
        $totalBerat = ($totalBerat === null || $i['berat'] === null) ? null : $totalBerat + $i['berat'] * $i['qty'];
    }
    if ($totalBerat !== null) $totalBerat += (int)(pengaturan()['berat_kemasan_gram'] ?? 0);

    $pdo->beginTransaction();
    $hari = date('Y-m-d');
    $pdo->prepare('INSERT INTO nomor_urut (tanggal, terakhir) VALUES (?, LAST_INSERT_ID(1))
                   ON DUPLICATE KEY UPDATE terakhir = LAST_INSERT_ID(terakhir + 1)')->execute([$hari]);
    $urut = (int)$pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    $kode = 'AM-' . date('ymd') . '-' . str_pad((string)$urut, 4, '0', STR_PAD_LEFT);

    $pdo->prepare('INSERT INTO pesanan (kode, nama_penerima, telepon, alamat, kecamatan, kota, kode_pos, kurir, catatan,
                   perlu_invoice, nama_invoice, kode_voucher, subtotal, total_berat_gram, ip_hash, dibuat)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
        ->execute([$kode, $data['nama'], $data['telepon'], $data['alamat'], $data['kecamatan'], $data['kota'], $data['pos'],
                   $data['kurir'], $data['catatan'], $data['invoice'] ? 1 : 0, $data['invoice'] ? $data['namaInvoice'] : '',
                   $data['voucher'], $subtotal, $totalBerat, $ip]);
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
    'item' => array_map(fn($i) => ['id' => $i['id'], 'nama' => $i['nama'], 'varian' => $i['varian'], 'harga' => $i['harga'], 'qty' => $i['qty']], $item),
]);
