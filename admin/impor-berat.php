<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

/*
 * Mengisi berat dan ukuran banyak barang sekaligus dari CSV (tabel isian owner yang diunduh sebagai CSV).
 * Kolom dikenali dari judulnya: Kode, Varian, Berat (gram), Panjang (cm), Lebar (cm), Tinggi (cm).
 * Sel berat yang kosong dilewati, jadi berat lama tidak terhapus.
 */
/* "1.200" = 1200 gram (titik ribuan), "1,5 kg" = 1500 gram */
function beratGram(string $teks): ?int {
    $kg = (bool)preg_match('/kg/i', $teks);
    $t = preg_replace('/[^\d.,]/', '', $teks);
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $t)) $t = str_replace('.', '', $t);
    $t = str_replace(',', '.', $t);
    if (!is_numeric($t)) return null;
    return (int)round((float)$t * ($kg ? 1000 : 1));
}

$laporan = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2_000_000) {
        pesanKilat('Berkas CSV tidak terbaca (maksimal 2 MB).');
        header('Location: impor-berat.php');
        exit;
    }
    $isi = (string)file_get_contents($f['tmp_name']);
    $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);
    $barisPertama = strtok($isi, "\n") ?: '';
    $pemisah = substr_count($barisPertama, ';') > substr_count($barisPertama, ',') ? ';' : ',';
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $isi);
    rewind($fh);

    $judul = array_map(fn($j) => mb_strtolower(trim((string)$j)), fgetcsv($fh, 0, $pemisah, '"', '') ?: []);
    $cariKolom = function (string $kata) use ($judul) {
        foreach ($judul as $i => $j) if (str_starts_with($j, $kata)) return $i;
        foreach ($judul as $i => $j) if (str_contains($j, $kata)) return $i;
        return null;
    };
    $k = ['kode' => $cariKolom('kode'), 'varian' => $cariKolom('varian'), 'berat' => $cariKolom('berat'),
          'panjang' => $cariKolom('panjang'), 'lebar' => $cariKolom('lebar'), 'tinggi' => $cariKolom('tinggi')];
    if ($k['kode'] === null || $k['berat'] === null) {
        pesanKilat('Judul kolom "Kode" dan "Berat" tidak ditemukan di baris pertama CSV.');
        header('Location: impor-berat.php');
        exit;
    }

    $pdo = db();
    $adaProduk = $pdo->query('SELECT id FROM produk')->fetchAll(PDO::FETCH_COLUMN);
    $adaProduk = array_flip(array_map('intval', $adaProduk));
    $adaVarian = [];
    foreach ($pdo->query('SELECT produk_id, nama FROM produk_varian') as $v) $adaVarian[$v['produk_id'] . '|' . mb_strtolower($v['nama'])] = $v['nama'];
    $ubahP = $pdo->prepare('UPDATE produk SET berat_gram = ?, panjang_cm = COALESCE(?, panjang_cm), lebar_cm = COALESCE(?, lebar_cm), tinggi_cm = COALESCE(?, tinggi_cm) WHERE id = ?');
    $ubahV = $pdo->prepare('UPDATE produk_varian SET berat_gram = ? WHERE produk_id = ? AND nama = ?');
    $ambil = fn(array $r, ?int $i) => $i === null ? '' : trim((string)($r[$i] ?? ''));
    $laporan = ['produk' => 0, 'varian' => 0, 'kosong' => 0, 'masalah' => []];
    $no = 1;
    $pdo->beginTransaction();
    while (($r = fgetcsv($fh, 0, $pemisah, '"', '')) !== false) {
        $no++;
        $kode = $ambil($r, $k['kode']);
        if ($kode === '') continue;
        if (!ctype_digit($kode) || !isset($adaProduk[(int)$kode])) { $laporan['masalah'][] = "baris $no: kode \"$kode\" tidak ada"; continue; }
        $teksBerat = $ambil($r, $k['berat']);
        if ($teksBerat === '') { $laporan['kosong']++; continue; }
        $berat = beratGram($teksBerat);
        if ($berat === null || $berat <= 0 || $berat > 100000) { $laporan['masalah'][] = "baris $no: berat \"$teksBerat\" tidak terbaca"; continue; }
        $varian = $ambil($r, $k['varian']);
        if ($varian !== '') {
            $namaAsli = $adaVarian[(int)$kode . '|' . mb_strtolower($varian)] ?? null;
            if ($namaAsli === null) { $laporan['masalah'][] = "baris $no: varian \"$varian\" tidak ada di kode $kode"; continue; }
            $ubahV->execute([$berat, (int)$kode, $namaAsli]);
            $laporan['varian']++;
            continue;
        }
        $ubahP->execute([$berat, desimalAtauNull($ambil($r, $k['panjang'])), desimalAtauNull($ambil($r, $k['lebar'])), desimalAtauNull($ambil($r, $k['tinggi'])), (int)$kode]);
        $laporan['produk']++;
    }
    $pdo->commit();
}

kepala('Impor berat dari CSV', 'impor-berat.php');
?>
<?php if ($laporan): ?>
  <div class="panel">
    <p><strong><?= $laporan['produk'] ?></strong> barang dan <strong><?= $laporan['varian'] ?></strong> varian diisi beratnya. <?= $laporan['kosong'] ?> baris dilewati karena berat masih kosong.</p>
    <?php if ($laporan['masalah']): ?>
      <p>Baris yang perlu dicek:</p>
      <ul><?php foreach (array_slice($laporan['masalah'], 0, 100) as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul>
    <?php endif ?>
  </div>
<?php endif ?>
<form method="post" enctype="multipart/form-data" class="panel">
  <?= kolomCsrf() ?>
  <p>Unggah tabel isian berat yang sudah diisi owner, dalam bentuk CSV. Dari Google Sheets: File → Download → CSV. Dari Excel: Save As → CSV.</p>
  <p class="kecil">Baris pertama harus berisi judul kolom, minimal <strong>Kode</strong> dan <strong>Berat (gram)</strong>. Kolom Panjang, Lebar, Tinggi, dan Varian boleh ada. Baris dengan nama varian tunggal mengisi berat varian itu saja.</p>
  <label>Berkas CSV <input type="file" name="csv" accept=".csv,text/csv" required></label>
  <button type="submit">Impor</button>
</form>
<?php kaki();
