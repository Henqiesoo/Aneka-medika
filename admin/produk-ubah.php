<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$q = $pdo->prepare('SELECT * FROM produk WHERE id = ?');
$q->execute([$id]);
$p = $q->fetch();
if (!$p) { http_response_code(404); kepala('Barang tidak ditemukan', 'produk.php'); kaki(); exit; }
$q = $pdo->prepare('SELECT * FROM produk_varian WHERE produk_id = ? ORDER BY urutan, id');
$q->execute([$id]);
$varian = $q->fetchAll();

$polaLink = ['ig' => '#^https://(www\.)?instagram\.com/#', 'fb' => '#^https://((www|m|web)\.)?(facebook\.com|fb\.watch)/#', 'yt' => '#^https://((www|m)\.)?(youtube\.com|youtu\.be)/#'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    $galat = [];
    $nama = mb_substr(trim((string)($_POST['nama'] ?? '')), 0, 255);
    $harga = angkaAtauNull($_POST['harga'] ?? '');
    if ($nama === '') $galat[] = 'nama kosong';
    if (!$harga) $galat[] = 'harga kosong';
    /* grosir: satu tingkat per baris, "jumlah minimal = harga per pcs", mis. 1000 = 3400 */
    $grosir = [];
    foreach (preg_split('/\R/', (string)($_POST['grosir'] ?? '')) ?: [] as $b) {
        if (trim($b) === '') continue;
        [$min, $hg] = array_map('angkaAtauNull', array_pad(explode('=', $b, 2), 2, ''));
        if (!$min || $min < 2 || !$hg || $hg >= (int)$harga) { $galat[] = 'harga grosir "' . trim($b) . '" belum benar (contoh: 1000 = 3400, dan harus lebih murah dari harga biasa)'; continue; }
        $grosir[$min] = ['min' => $min, 'harga' => $hg];
    }
    ksort($grosir);
    $link = [];
    foreach ($polaLink as $k => $pola) {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($v !== '' && (!preg_match($pola, $v) || preg_match('/[\s"<>]/', $v))) $galat[] = "link $k harus diawali alamat resmi (https://...)";
        $link[$k] = mb_substr($v, 0, 255);
    }
    if ($galat) {
        pesanKilat('Belum disimpan: ' . implode(', ', $galat) . '.');
        header('Location: produk-ubah.php?id=' . $id);
        exit;
    }
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE produk SET nama = ?, kategori = ?, harga = ?, harga_maks = ?, harga_coret = ?, habis = ?, aktif = ?,
                   berat_gram = ?, panjang_cm = ?, lebar_cm = ?, tinggi_cm = ?, izin_edar = ?, ig = ?, fb = ?, yt = ?, deskripsi = ?, grosir = ?
                   WHERE id = ?')
        ->execute([$nama, in_array($_POST['kategori'] ?? '', KATEGORI, true) ? $_POST['kategori'] : 'Lainnya', $harga,
                   (int)angkaAtauNull($_POST['harga_maks'] ?? ''), (int)angkaAtauNull($_POST['harga_coret'] ?? ''),
                   isset($_POST['habis']) ? 1 : 0, isset($_POST['aktif']) ? 1 : 0, angkaAtauNull($_POST['berat_gram'] ?? ''),
                   desimalAtauNull($_POST['panjang_cm'] ?? ''), desimalAtauNull($_POST['lebar_cm'] ?? ''), desimalAtauNull($_POST['tinggi_cm'] ?? ''),
                   mb_substr(trim((string)($_POST['izin_edar'] ?? '')), 0, 60), $link['ig'], $link['fb'], $link['yt'],
                   (string)($_POST['deskripsi'] ?? ''), $grosir ? json_encode(array_values($grosir)) : null, $id]);
    $ubahV = $pdo->prepare('UPDATE produk_varian SET harga = ?, harga_coret = ?, habis = ?, berat_gram = ? WHERE id = ? AND produk_id = ?');
    foreach ($varian as $v) {
        $vid = (int)$v['id'];
        if (!isset($_POST['v_harga'][$vid])) continue;
        $ubahV->execute([angkaAtauNull($_POST['v_harga'][$vid] ?? ''), angkaAtauNull($_POST['v_coret'][$vid] ?? ''),
                         isset($_POST['v_habis'][$vid]) ? 1 : 0, angkaAtauNull($_POST['v_berat'][$vid] ?? ''), $vid, $id]);
    }
    $pdo->commit();
    pesanKilat('Barang disimpan. Etalase memakai data baru dalam 1 menit.');
    header('Location: produk-ubah.php?id=' . $id);
    exit;
}

$nilaiAngka = fn($n) => $n === null ? '' : (string)(int)$n;
$nilaiDes = fn($n) => $n === null ? '' : rtrim(rtrim((string)$n, '0'), '.');
kepala('[' . $p['id'] . '] ' . $p['nama'], 'produk.php');
?>
<p><a href="produk.php">← Semua barang</a></p>
<form method="post">
  <?= kolomCsrf() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
  <section class="panel">
    <h2>Data barang</h2>
    <label>Nama <input name="nama" value="<?= e($p['nama']) ?>" required maxlength="255"></label>
    <div class="isian">
      <label>Kategori <select name="kategori"><?php foreach (KATEGORI as $k): ?><option<?= $p['kategori'] === $k ? ' selected' : '' ?>><?= e($k) ?></option><?php endforeach ?></select></label>
      <label>Harga (Rp) <input name="harga" inputmode="numeric" value="<?= $nilaiAngka($p['harga']) ?>" required></label>
      <label>Harga tertinggi bila ada varian <input name="harga_maks" inputmode="numeric" value="<?= $p['harga_maks'] ? (int)$p['harga_maks'] : '' ?>"></label>
      <label>Harga coret <input name="harga_coret" inputmode="numeric" value="<?= $p['harga_coret'] ? (int)$p['harga_coret'] : '' ?>"></label>
      <label>Nomor izin edar <input name="izin_edar" value="<?= e($p['izin_edar']) ?>" placeholder="AKL / AKD / PKD ..."></label>
    </div>
    <?php if (!$varian): ?>
    <label>Harga grosir, satu tingkat per baris (jumlah minimal = harga per pcs). Kosongkan bila tidak ada.
      <textarea name="grosir" rows="4" placeholder="1000 = 3400"><?php foreach ((array)json_decode((string)$p['grosir'], true) as $g) echo e((int)$g['min'] . ' = ' . (int)$g['harga']) . "\n" ?></textarea></label>
    <?php endif ?>
    <p class="centang">
      <label><input type="checkbox" name="aktif"<?= $p['aktif'] ? ' checked' : '' ?>> Tampil di etalase</label>
      <label><input type="checkbox" name="habis"<?= $p['habis'] ? ' checked' : '' ?>> Stok habis</label>
    </p>
  </section>
  <section class="panel">
    <h2>Berat dan ukuran paket</h2>
    <p class="kecil">Berat sesudah dikemas, seperti yang dipakai di Shopee Seller Center. Kosongkan bila belum tahu, jangan ditebak.</p>
    <div class="isian">
      <label>Berat (gram) <input name="berat_gram" inputmode="numeric" value="<?= $nilaiAngka($p['berat_gram']) ?>"></label>
      <label>Panjang (cm) <input name="panjang_cm" inputmode="decimal" value="<?= $nilaiDes($p['panjang_cm']) ?>"></label>
      <label>Lebar (cm) <input name="lebar_cm" inputmode="decimal" value="<?= $nilaiDes($p['lebar_cm']) ?>"></label>
      <label>Tinggi (cm) <input name="tinggi_cm" inputmode="decimal" value="<?= $nilaiDes($p['tinggi_cm']) ?>"></label>
    </div>
  </section>
  <?php if ($varian): ?>
  <section class="panel">
    <h2>Varian</h2>
    <p class="kecil">Harga atau berat varian yang kosong ikut harga/berat barang di atas.</p>
    <div class="gulir"><table>
      <thead><tr><th>Varian</th><th>Harga</th><th>Harga coret</th><th>Berat (g)</th><th>Habis</th></tr></thead>
      <tbody>
      <?php foreach ($varian as $v): $vid = (int)$v['id']; ?>
        <tr><td><?= e($v['nama']) ?></td>
          <td><input name="v_harga[<?= $vid ?>]" inputmode="numeric" value="<?= $nilaiAngka($v['harga']) ?>" size="9"></td>
          <td><input name="v_coret[<?= $vid ?>]" inputmode="numeric" value="<?= $nilaiAngka($v['harga_coret']) ?>" size="9"></td>
          <td><input name="v_berat[<?= $vid ?>]" inputmode="numeric" value="<?= $nilaiAngka($v['berat_gram']) ?>" size="6"></td>
          <td><input type="checkbox" name="v_habis[<?= $vid ?>]"<?= $v['habis'] ? ' checked' : '' ?> aria-label="<?= e($v['nama']) ?> habis"></td></tr>
      <?php endforeach ?>
      </tbody>
    </table></div>
  </section>
  <?php endif ?>
  <section class="panel">
    <h2>Video dan deskripsi</h2>
    <div class="isian">
      <label>Video Instagram <input name="ig" value="<?= e($p['ig']) ?>" placeholder="https://www.instagram.com/..."></label>
      <label>Video Facebook <input name="fb" value="<?= e($p['fb']) ?>" placeholder="https://www.facebook.com/..."></label>
      <label>Link video YouTube <input name="yt" value="<?= e($p['yt']) ?>" placeholder="https://youtu.be/..."></label>
    </div>
    <p class="kecil">Link video YouTube berlaku untuk semua varian barang ini. Bila diisi, halaman barang menampilkan "Ingin penjelasan lengkap dan melihat produknya? Tonton videonya di YouTube". Kosongkan untuk menghapus.</p>
    <label>Deskripsi <textarea name="deskripsi" rows="10"><?= e($p['deskripsi']) ?></textarea></label>
  </section>
  <button type="submit">Simpan barang</button>
</form>
<?php kaki();
