<?php
declare(strict_types=1);
/*
 * Menyusun konteks katalog untuk asisten AI dari data/produk.json:
 *  - DAFTAR LENGKAP semua barang (ringkas: kode, nama, kategori, harga, varian) agar AI tahu semua produk;
 *  - DETAIL barang yang paling cocok dengan pertanyaan (deskripsi, spesifikasi, rating, terjual)
 *    agar AI bisa menjelaskan dan menawarkan tanpa mengarang.
 */
function rp(int $n): string { return 'Rp' . number_format($n, 0, ',', '.'); }

function kataKunci(string $teks): array {
    $teks = mb_strtolower($teks);
    $teks = preg_replace('/[^a-z0-9\s]+/u', ' ', $teks) ?? '';
    $buang = ['yang','dan','ada','apa','untuk','buat','saya','mau','cari','berapa','harga','ini','itu','dong','kak','min','gan','bisa','tidak','gak','nggak','ya','di','ke','dari','dengan','atau','juga','yg','utk','sama','beli','jual','ready','stok','barang','produk'];
    $k = array_filter(preg_split('/\s+/', $teks) ?: [], fn($w) => mb_strlen($w) >= 3 && !in_array($w, $buang, true));
    return array_values(array_unique($k));
}

/* Kode barang yang tampil di etalase (aktif = 1 di database). null bila database tidak bisa dibaca. */
function kodeTampil(): ?array {
    try {
        require_once __DIR__ . '/inti.php';
        $ids = db()->query('SELECT id FROM produk WHERE aktif = 1')->fetchAll(PDO::FETCH_COLUMN);
        return array_fill_keys(array_map('intval', $ids), true);
    } catch (Throwable $e) {
        error_log('katalog.php: ' . $e->getMessage());
        return null;
    }
}

function bangunKonteks(string $dataFile, string $pertanyaan, int $maksDetail = 10): string {
    if (!is_file($dataFile)) return "KATALOG: (tidak tersedia)\n";
    $d = json_decode((string)file_get_contents($dataFile), true);
    $produk = array_values(array_filter($d['produk'] ?? [], fn($p) => empty($p['arsip'])));
    // AI hanya menawarkan barang yang tampil di etalase: barang yang disembunyikan lewat admin ikut hilang dari chat
    $tampil = kodeTampil();
    if ($tampil !== null) $produk = array_values(array_filter($produk, fn($p) => isset($tampil[(int)$p['kode']])));
    $kunci = kataKunci($pertanyaan);

    $daftar = '';
    $skor = [];
    foreach ($produk as $i => $p) {
        $harga = rp((int)$p['harga']) . (!empty($p['hargaMaks']) ? '-' . rp((int)$p['hargaMaks']) : '');
        $daftar .= '[' . $p['kode'] . '] ' . $p['nama'] . ' | ' . $p['kategori'] . ' | ' . $harga . (!empty($p['habis']) ? ' | HABIS' : '') . "\n";
        // skor kecocokan sederhana: kata kunci di nama (bobot 3), kategori/merek (2), deskripsi (1)
        $nama = mb_strtolower($p['nama']);
        $lain = mb_strtolower($p['kategori'] . ' ' . ($p['spek']['merek'] ?? ''));
        $desk = mb_strtolower(mb_substr((string)($p['deskripsi'] ?? ''), 0, 1500));
        $s = 0;
        foreach ($kunci as $k) {
            if (str_contains($nama, $k)) $s += 3;
            if (str_contains($lain, $k)) $s += 2;
            if (str_contains($desk, $k)) $s += 1;
        }
        if (preg_match('/\b' . preg_quote((string)$p['kode'], '/') . '\b/', $pertanyaan) && preg_match('/kode/i', $pertanyaan)) $s += 10;
        if ($s > 0) $skor[$i] = $s + min(2, ((int)($p['terjual'] ?? 0)) / 500);
    }
    arsort($skor);
    $detail = '';
    foreach (array_slice(array_keys($skor), 0, $maksDetail) as $i) {
        $p = $produk[$i];
        $baris = ['KODE ' . $p['kode'] . ': ' . $p['nama'], 'Kategori: ' . $p['kategori']];
        $baris[] = 'Harga: ' . rp((int)$p['harga']) . (!empty($p['hargaMaks']) ? ' sampai ' . rp((int)$p['hargaMaks']) : '') . (!empty($p['habis']) ? ' (STOK HABIS)' : '');
        if (!empty($p['varian'])) {
            $v = array_map(fn($x) => $x['nama'] . (isset($x['harga']) ? ' ' . rp((int)$x['harga']) : '') . (!empty($x['habis']) ? ' (habis)' : ''), array_slice(array_values(array_filter($p['varian'], fn($x) => empty($x['arsip']))), 0, 20));
            $baris[] = 'Varian: ' . implode('; ', $v);
        }
        foreach (['merek' => 'Merek', 'asal' => 'Asal', 'dari' => 'Dikirim dari'] as $k => $label) if (!empty($p['spek'][$k])) $baris[] = $label . ': ' . $p['spek'][$k];
        // rating per barang tidak diberikan ke AI: di etalase juga disembunyikan (21 Des 2026)
        if (false && !empty($p['rating'])) $baris[] = 'Rating di Shopee: ' . $p['rating'] . ' dari ' . (int)($p['jumlahUlasan'] ?? 0) . ' ulasan';
        if (!empty($p['grosir'])) $baris[] = 'Harga grosir per pcs: ' . implode('; ', array_map(fn($g) => 'mulai ' . number_format((int)$g['min'], 0, ',', '.') . ' pcs ' . rp((int)$g['harga']), $p['grosir']));
        if (!empty($p['izin'])) $baris[] = 'Nomor izin edar (dari penjual): ' . $p['izin'];
        if (!empty($p['terjual'])) $baris[] = 'Terjual di Shopee: ' . (int)$p['terjual'] . (!empty($p['terjualPlus']) ? '+' : '');
        if (!empty($p['deskripsi'])) $baris[] = 'Deskripsi penjual: ' . preg_replace('/\s+/', ' ', mb_substr((string)$p['deskripsi'], 0, 700));
        $detail .= implode("\n", $baris) . "\n---\n";
    }
    return "DAFTAR SEMUA BARANG (kode | nama | kategori | harga):\n" . $daftar .
        "\nDETAIL BARANG YANG PALING COCOK DENGAN PERTANYAAN:\n" . ($detail !== '' ? $detail : "(tidak ada yang cocok; gunakan daftar di atas atau tanyakan kebutuhan pembeli)\n");
}
