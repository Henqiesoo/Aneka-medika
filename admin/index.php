<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

$status = array_key_exists($_GET['status'] ?? '', STATUS) ? $_GET['status'] : '';
$cari = trim((string)($_GET['cari'] ?? ''));
$hal = max(1, (int)($_GET['hal'] ?? 1));
$per = 50;

$syarat = [];
$nilai = [];
if ($status !== '') { $syarat[] = 'status = ?'; $nilai[] = $status; }
if ($cari !== '') {
    $syarat[] = '(kode LIKE ? OR nama_penerima LIKE ? OR telepon LIKE ?)';
    $pola = '%' . addcslashes($cari, '%_\\') . '%';
    array_push($nilai, $pola, $pola, $pola);
}
$where = $syarat ? 'WHERE ' . implode(' AND ', $syarat) : '';

$pdo = db();
$q = $pdo->prepare("SELECT COUNT(*) FROM pesanan $where");
$q->execute($nilai);
$jumlah = (int)$q->fetchColumn();
$q = $pdo->prepare("SELECT id, kode, status, nama_penerima, kota, kurir, subtotal, potongan, ongkir, total_berat_gram, dibuat
                    FROM pesanan $where ORDER BY id DESC LIMIT $per OFFSET " . (($hal - 1) * $per));
$q->execute($nilai);
$daftar = $q->fetchAll();
$hitung = $pdo->query('SELECT status, COUNT(*) n FROM pesanan GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

kepala('Pesanan', 'index.php');
?>
<form class="saring" method="get">
  <select name="status">
    <option value="">Semua status (<?= array_sum($hitung) ?>)</option>
    <?php foreach (STATUS as $k => $label): ?>
      <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?> (<?= (int)($hitung[$k] ?? 0) ?>)</option>
    <?php endforeach ?>
  </select>
  <input name="cari" value="<?= e($cari) ?>" placeholder="Kode, nama, atau no. HP">
  <button type="submit">Tampilkan</button>
</form>

<?php if (!$daftar): ?>
  <p>Belum ada pesanan<?= $status || $cari ? ' yang cocok' : '' ?>.</p>
<?php else: ?>
<div class="gulir"><table>
  <thead><tr><th>Kode</th><th>Waktu</th><th>Penerima</th><th>Kurir</th><th class="kanan">Barang</th><th class="kanan">Berat</th><th>Status</th></tr></thead>
  <tbody>
  <?php foreach ($daftar as $p): ?>
    <tr>
      <td><a href="pesanan.php?id=<?= (int)$p['id'] ?>"><?= e($p['kode']) ?></a></td>
      <td><?= e(date('d/m H:i', strtotime($p['dibuat']))) ?></td>
      <td><?= e($p['nama_penerima']) ?><br><span class="kecil"><?= e($p['kota']) ?></span></td>
      <td><?= e($p['kurir']) ?></td>
      <td class="kanan"><?= rp((int)$p['subtotal'] - (int)$p['potongan']) ?></td>
      <td class="kanan"><?= $p['total_berat_gram'] === null ? '<span class="abu">belum lengkap</span>' : e(number_format((int)$p['total_berat_gram'], 0, ',', '.')) . ' g' ?></td>
      <td><span class="status s-<?= e($p['status']) ?>"><?= e(STATUS[$p['status']] ?? $p['status']) ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php if ($jumlah > $per): ?>
  <p class="halaman">
    <?php for ($i = 1; $i <= (int)ceil($jumlah / $per); $i++): ?>
      <?php if ($i === $hal): ?><strong><?= $i ?></strong><?php else: ?><a href="?<?= e(http_build_query(['status' => $status, 'cari' => $cari, 'hal' => $i])) ?>"><?= $i ?></a><?php endif ?>
    <?php endfor ?>
  </p>
<?php endif ?>
<?php endif ?>
<?php kaki();
