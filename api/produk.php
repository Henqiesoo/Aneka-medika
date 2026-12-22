<?php
declare(strict_types=1);
/*
 * GET api/produk.php -> daftar barang aktif dari MySQL, bentuknya sama dengan data/produk.json
 * supaya app.js cukup mengganti alamat. Berat barang tidak ikut dikirim ke browser.
 */
require __DIR__ . '/inti.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') jsonKeluar(405, ['error' => 'metode']);

try {
    $pdo = db();
    $produk = $pdo->query('SELECT * FROM produk WHERE aktif = 1 ORDER BY id')->fetchAll();
    $varian = [];
    foreach ($pdo->query('SELECT * FROM produk_varian ORDER BY produk_id, urutan, id') as $v) $varian[(int)$v['produk_id']][] = $v;
} catch (Throwable $e) {
    error_log('api/produk.php: ' . $e->getMessage());
    jsonKeluar(503, ['error' => 'data belum tersedia']);
}

$json = fn(?string $t, $awal) => ($t !== null && $t !== '' && is_array($x = json_decode($t, true))) ? $x : $awal;
$angka = fn($n) => $n === null ? null : (int)$n;

$keluar = [];
$terbaru = '';
foreach ($produk as $p) {
    $id = (int)$p['id'];
    $baris = [
        'kode' => $id,
        'nama' => $p['nama'],
        'kategori' => $p['kategori'],
        'harga' => (int)$p['harga'],
        'hargaMaks' => (int)$p['harga_maks'],
        'coret' => (int)$p['harga_coret'],
        'diskon' => $p['diskon'],
        'habis' => (bool)$p['habis'],
        'foto' => $json($p['foto'], []),
        'varian' => [],
        'tier' => $json($p['tier'], []),
        'deskripsi' => (string)$p['deskripsi'],
        'spek' => (object)$json($p['spek'], []),
        'terjual' => (int)$p['terjual'],
        'terjualPlus' => (bool)$p['terjual_plus'],
        'rating' => (float)$p['rating'],
        'jumlahUlasan' => (int)$p['jumlah_ulasan'],
        'ulasan' => $json($p['ulasan'], []),
        'sumber' => $p['sumber'],
        'diambil' => (string)$p['diambil'],
        'izin' => $p['izin_edar'],
    ];
    if ($g = $json($p['grosir'], [])) $baris['grosir'] = $g;
    foreach (['ig', 'fb', 'yt'] as $k) if ($p[$k] !== '') $baris[$k] = $p[$k];
    foreach ($varian[$id] ?? [] as $v) {
        if (!empty($v['arsip'])) continue;  // varian arsip (mis. merek lama) tidak tampil
        $isi = ['nama' => $v['nama'], 'habis' => (bool)$v['habis']];
        if ($v['harga'] !== null) $isi['harga'] = (int)$v['harga'];
        if ($v['harga_coret'] !== null) $isi['coret'] = (int)$v['harga_coret'];
        if ($v['stok'] !== null) $isi['stok'] = $angka($v['stok']);
        if ($v['foto'] !== '') $isi['foto'] = $v['foto'];
        $baris['varian'][] = $isi;
    }
    if ($p['diambil'] && $p['diambil'] > $terbaru) $terbaru = $p['diambil'];
    $keluar[] = $baris;
}

header('Cache-Control: public, max-age=60');
jsonKeluar(200, ['dibuat' => $terbaru, 'sumberShopee' => ['url' => 'https://shopee.co.id/anekamedica', 'diambil' => $terbaru], 'produk' => $keluar]);
