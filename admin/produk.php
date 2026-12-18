<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

$cari = trim((string)($_GET['cari'] ?? ''));
$saring = (string)($_GET['saring'] ?? '');
$syarat = [];
$nilai = [];
if ($cari !== '') {
    if (ctype_digit($cari)) { $syarat[] = 'id = ?'; $nilai[] = (int)$cari; }
    else { $syarat[] = 'nama LIKE ?'; $nilai[] = '%' . addcslashes($cari, '%_\\') . '%'; }
}
if ($saring === 'tanpa-berat') $syarat[] = 'berat_gram IS NULL';
if ($saring === 'tersembunyi') $syarat[] = 'aktif = 0';
if ($saring === 'habis') $syarat[] = 'habis = 1';
$where = $syarat ? 'WHERE ' . implode(' AND ', $syarat) : '';

$pdo = db();
$q = $pdo->prepare("SELECT p.id, p.nama, p.kategori, p.harga, p.harga_maks, p.habis, p.aktif, p.berat_gram,
                    (SELECT COUNT(*) FROM produk_varian v WHERE v.produk_id = p.id) AS jml_varian
                    FROM produk p $where ORDER BY p.id");
$q->execute($nilai);
$daftar = $q->fetchAll();
$tanpaBerat = (int)$pdo->query('SELECT COUNT(*) FROM produk WHERE berat_gram IS NULL AND aktif = 1')->fetchColumn();

kepala('Barang', 'produk.php');
?>
<?php if ($tanpaBerat): ?><p class="info"><?= $tanpaBerat ?> barang aktif belum punya berat. Berat dipakai untuk menghitung ongkir, jadi isi lewat menu Impor berat atau satu per satu.</p><?php endif ?>
<form class="saring" method="get">
  <input name="cari" value="<?= e($cari) ?>" placeholder="Nama atau kode barang">
  <select name="saring">
    <option value="">Semua barang</option>
    <option value="tanpa-berat"<?= $saring === 'tanpa-berat' ? ' selected' : '' ?>>Belum ada berat</option>
    <option value="habis"<?= $saring === 'habis' ? ' selected' : '' ?>>Stok habis</option>
    <option value="tersembunyi"<?= $saring === 'tersembunyi' ? ' selected' : '' ?>>Disembunyikan</option>
  </select>
  <button type="submit">Tampilkan</button>
</form>
<p class="kecil"><?= count($daftar) ?> barang</p>
<div class="gulir"><table>
  <thead><tr><th class="kanan">Kode</th><th>Nama</th><th>Kategori</th><th class="kanan">Harga</th><th class="kanan">Berat</th><th>Keterangan</th></tr></thead>
  <tbody>
  <?php foreach ($daftar as $p): ?>
    <tr<?= $p['aktif'] ? '' : ' class="redup"' ?>>
      <td class="kanan"><?= (int)$p['id'] ?></td>
      <td><a href="produk-ubah.php?id=<?= (int)$p['id'] ?>"><?= e($p['nama']) ?></a></td>
      <td><?= e($p['kategori']) ?></td>
      <td class="kanan"><?= rp($p['harga']) ?><?= $p['harga_maks'] > $p['harga'] ? '–' . rp($p['harga_maks']) : '' ?></td>
      <td class="kanan"><?= $p['berat_gram'] === null ? '<span class="abu">kosong</span>' : (int)$p['berat_gram'] . ' g' ?></td>
      <td class="kecil"><?= implode(' · ', array_filter([$p['jml_varian'] ? $p['jml_varian'] . ' varian' : '', $p['habis'] ? 'habis' : '', $p['aktif'] ? '' : 'disembunyikan'])) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php kaki();
