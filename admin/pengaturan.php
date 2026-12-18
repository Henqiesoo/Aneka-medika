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

$pdo = db();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    $simpan = $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)');
    foreach (array_keys($kolom) as $k) {
        $v = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 500);
        if ($k === 'berat_kemasan_gram') $v = (string)(int)angkaAtauNull($v);
        if ($k === 'gudang_kode_pos' && $v !== '' && !preg_match('/^\d{5}$/', $v)) { pesanKilat('Kode pos harus 5 angka. Belum disimpan.'); header('Location: pengaturan.php'); exit; }
        $simpan->execute([$k, $v]);
    }
    pesanKilat('Alamat gudang disimpan.');
    header('Location: pengaturan.php');
    exit;
}
$nilai = pengaturan();
kepala('Alamat gudang', 'pengaturan.php');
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
  <button type="submit">Simpan</button>
</form>
<?php kaki();
