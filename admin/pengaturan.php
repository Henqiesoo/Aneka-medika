<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

$kolom = [
    'gudang_nama_pengirim' => ['Nama pengirim', 'Nama di label paket'],
    'gudang_telepon' => ['No. HP pengirim', 'Dipakai kurir saat pick-up'],
    'gudang_alamat' => ['Alamat gudang', 'Jalan, nomor, RT/RW, patokan'],
    'gudang_kelurahan' => ['Kelurahan', ''],
    'gudang_kecamatan' => ['Kecamatan', ''],
    'gudang_kota' => ['Kota / kabupaten', ''],
    'gudang_provinsi' => ['Provinsi', ''],
    'gudang_kode_pos' => ['Kode pos', '5 angka'],
    'gudang_titik_peta' => ['Titik Google Maps', 'Link share lokasi, untuk kurir instan'],
    'berat_kemasan_gram' => ['Tambahan berat kemasan per pesanan (gram)', 'Dus/bubble wrap. 0 bila berat barang sudah termasuk kemasan'],
];
// Rekening tujuan transfer. Tampil ke pembeli setelah pesanan dikirim; diisi pemilik toko sendiri.
$kolomRekening = [
    'rekening_bank' => ['Nama bank', 'Contoh: BCA'],
    'rekening_nomor' => ['Nomor rekening', 'Angka saja, tanpa spasi atau titik'],
    'rekening_atas_nama' => ['Atas nama', 'Persis seperti di buku tabungan'],
];

$pdo = db();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    $simpan = $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    $rek = [];
    foreach (array_keys($kolomRekening) as $k) $rek[$k] = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 80);
    $rek['rekening_nomor'] = preg_replace('/[\s.\-]/', '', $rek['rekening_nomor']);
    if ($rek['rekening_nomor'] !== '' && !preg_match('/^\d{6,20}$/', $rek['rekening_nomor'])) { pesanKilat('Nomor rekening harus angka (6 sampai 20 digit). Belum disimpan.'); header('Location: pengaturan.php'); exit; }
    $terisi = count(array_filter($rek, fn($v) => $v !== ''));
    if ($terisi > 0 && $terisi < 3) { pesanKilat('Isi nama bank, nomor rekening, dan atas nama sekaligus, atau kosongkan ketiganya. Belum disimpan.'); header('Location: pengaturan.php'); exit; }
    foreach (array_keys($kolom) as $k) {
        $v = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 500);
        if ($k === 'berat_kemasan_gram') $v = (string)(int)angkaAtauNull($v);
        if ($k === 'gudang_kode_pos' && $v !== '' && !preg_match('/^\d{5}$/', $v)) { pesanKilat('Kode pos harus 5 angka. Belum disimpan.'); header('Location: pengaturan.php'); exit; }
        $simpan->execute([$k, $v]);
    }
    foreach ($rek as $k => $v) $simpan->execute([$k, $v]);
    pesanKilat('Pengaturan disimpan.');
    header('Location: pengaturan.php');
    exit;
}
$nilai = pengaturan();
kepala('Gudang dan rekening', 'pengaturan.php');
?>
<p class="kecil">Alamat asal pengiriman. Dipakai untuk menghitung ongkir dan untuk label paket. Tidak tampil di etalase.</p>
<form method="post" class="panel">
  <?= kolomCsrf() ?>
  <?php foreach ($kolom as $k => [$label, $bantu]): ?>
    <label><?= e($label) ?><?php if ($k === 'gudang_alamat'): ?>
      <textarea name="<?= e($k) ?>" rows="2"><?= e($nilai[$k] ?? '') ?></textarea>
    <?php else: ?>
      <input name="<?= e($k) ?>" value="<?= e($nilai[$k] ?? '') ?>"<?= in_array($k, ['gudang_kode_pos', 'berat_kemasan_gram'], true) ? ' inputmode="numeric"' : '' ?>>
    <?php endif ?><?php if ($bantu): ?><span class="kecil"><?= e($bantu) ?></span><?php endif ?></label>
  <?php endforeach ?>
  <h2>Rekening pembayaran</h2>
  <p class="kecil">Tampil ke pembeli setelah mereka mengirim pesanan, dengan tombol salin. Kosongkan ketiganya bila nomor rekening hanya dikirim lewat WhatsApp. Periksa ulang angkanya sebelum menyimpan: pembeli akan transfer ke nomor ini.</p>
  <?php foreach ($kolomRekening as $k => [$label, $bantu]): ?>
    <label><?= e($label) ?>
      <input name="<?= e($k) ?>" value="<?= e($nilai[$k] ?? '') ?>" autocomplete="off"<?= $k === 'rekening_nomor' ? ' inputmode="numeric"' : '' ?>>
      <span class="kecil"><?= e($bantu) ?></span></label>
  <?php endforeach ?>
  <button type="submit">Simpan</button>
</form>
<?php kaki();
