<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    $status = array_key_exists($_POST['status'] ?? '', STATUS) ? $_POST['status'] : 'baru';
    $pdo->prepare('UPDATE pesanan SET status = ?, ongkir = ?, potongan = ?, resi = ?, catatan_admin = ? WHERE id = ?')
        ->execute([$status, angkaAtauNull($_POST['ongkir'] ?? ''), (int)angkaAtauNull($_POST['potongan'] ?? ''),
                   mb_substr(trim((string)($_POST['resi'] ?? '')), 0, 60), mb_substr(trim((string)($_POST['catatan_admin'] ?? '')), 0, 2000), $id]);
    pesanKilat('Pesanan disimpan.');
    header('Location: pesanan.php?id=' . $id);
    exit;
}

$q = $pdo->prepare('SELECT * FROM pesanan WHERE id = ?');
$q->execute([$id]);
$p = $q->fetch();
if (!$p) { http_response_code(404); kepala('Pesanan tidak ditemukan'); kaki(); exit; }
$q = $pdo->prepare('SELECT * FROM pesanan_item WHERE pesanan_id = ? ORDER BY id');
$q->execute([$id]);
$item = $q->fetchAll();

$total = (int)$p['subtotal'] - (int)$p['potongan'] + (int)($p['ongkir'] ?? 0);
$hp = preg_replace('/^(\+?62|0)/', '62', $p['telepon']);
kepala('Pesanan ' . $p['kode'], 'index.php');
?>
<p><a href="index.php">← Semua pesanan</a></p>
<div class="dua-kolom">
  <section class="panel">
    <h2>Penerima</h2>
    <p><strong><?= e($p['nama_penerima']) ?></strong> · <?= e($p['telepon']) ?>
      · <a href="https://wa.me/<?= e($hp) ?>" target="_blank" rel="noopener">buka WhatsApp</a></p>
    <p><?= nl2br(e($p['alamat'])) ?><br>Kec. <?= e($p['kecamatan']) ?>, <?= e($p['kota']) ?> <?= e($p['kode_pos']) ?></p>
    <p>Kurir: <?= e($p['kurir']) ?><?= $p['perlu_invoice'] ? '<br>Invoice atas nama: ' . e($p['nama_invoice']) : '' ?></p>
    <?php if ($p['catatan']): ?><p>Catatan pembeli: <?= nl2br(e($p['catatan'])) ?></p><?php endif ?>
    <?php if ($p['kode_voucher']): ?><p>Kode voucher dari pembeli: <strong><?= e($p['kode_voucher']) ?></strong> (cek dulu sebelum mengisi potongan)</p><?php endif ?>
    <p class="kecil">Masuk <?= e(date('d M Y H:i', strtotime($p['dibuat']))) ?> WIB</p>
  </section>
  <section class="panel">
    <h2>Barang</h2>
    <table>
      <thead><tr><th>Barang</th><th class="kanan">Jml</th><th class="kanan">Harga</th><th class="kanan">Berat/pcs</th></tr></thead>
      <tbody>
      <?php foreach ($item as $i): ?>
        <tr><td>[<?= (int)$i['produk_id'] ?>] <?= e($i['nama_produk']) ?><?= $i['varian'] !== '' ? '<br><span class="kecil">' . e($i['varian']) . '</span>' : '' ?></td>
          <td class="kanan"><?= (int)$i['qty'] ?></td><td class="kanan"><?= rp($i['harga'] * $i['qty']) ?></td>
          <td class="kanan"><?= $i['berat_gram'] === null ? '<span class="abu">?</span>' : (int)$i['berat_gram'] . ' g' ?></td></tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <p>Subtotal <?= rp($p['subtotal']) ?><?= $p['potongan'] ? ' · potongan −' . rp($p['potongan']) : '' ?><?= $p['ongkir'] !== null ? ' · ongkir ' . rp($p['ongkir']) : '' ?><br>
      <strong>Total <?= rp($total) ?></strong><?= $p['ongkir'] === null ? ' (ongkir belum diisi)' : '' ?></p>
    <p>Berat kirim: <?= $p['total_berat_gram'] === null ? 'belum bisa dihitung, ada barang yang beratnya belum diisi' : number_format((int)$p['total_berat_gram'], 0, ',', '.') . ' gram' ?></p>
  </section>
</div>

<form method="post" class="panel">
  <?= kolomCsrf() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
  <h2>Proses pesanan</h2>
  <div class="isian">
    <label>Status <select name="status"><?php foreach (STATUS as $k => $label): ?><option value="<?= e($k) ?>"<?= $p['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    <label>Ongkir (Rp) <input name="ongkir" inputmode="numeric" value="<?= $p['ongkir'] === null ? '' : (int)$p['ongkir'] ?>"></label>
    <label>Potongan voucher (Rp) <input name="potongan" inputmode="numeric" value="<?= (int)$p['potongan'] ?: '' ?>"></label>
    <label>No. resi <input name="resi" value="<?= e($p['resi']) ?>"></label>
  </div>
  <label>Catatan admin (tidak terlihat pembeli) <textarea name="catatan_admin" rows="3"><?= e($p['catatan_admin']) ?></textarea></label>
  <button type="submit">Simpan</button>
</form>
<?php kaki();
