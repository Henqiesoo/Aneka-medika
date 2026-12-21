<?php
declare(strict_types=1);
/*
 * Menghitung isi keranjang dari database: harga, varian, dan berat. Dipakai api/pesanan.php dan api/ongkir.php,
 * supaya harga dan berat tidak pernah diambil dari browser. Hanya di-include.
 */
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

/* $baris: [['id' => 12, 'v' => 'Merah', 'qty' => 1], ...]. Balasan: [item, subtotal, totalBerat|null]. */
function hitungKeranjang(array $baris): array {
    $pdo = db();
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
    return [$item, $subtotal, $totalBerat];
}
