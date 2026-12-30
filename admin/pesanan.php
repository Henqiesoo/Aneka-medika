<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';
wajibMasuk();

$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    if (($_POST['aksi'] ?? '') === 'pickup') { mintaPickup($pdo, $id); header('Location: pesanan.php?id=' . $id); exit; }
    $status = array_key_exists($_POST['status'] ?? '', STATUS) ? $_POST['status'] : 'baru';
    $pdo->prepare('UPDATE pesanan SET status = ?, ongkir = ?, potongan = ?, resi = ?, catatan_admin = ? WHERE id = ?')
        ->execute([$status, angkaAtauNull($_POST['ongkir'] ?? ''), (int)angkaAtauNull($_POST['potongan'] ?? ''),
                   mb_substr(trim((string)($_POST['resi'] ?? '')), 0, 60), mb_substr(trim((string)($_POST['catatan_admin'] ?? '')), 0, 2000), $id]);
    pesanKilat('Pesanan disimpan.');
    header('Location: pesanan.php?id=' . $id);
    exit;
}

/* Pesan kurir lewat Biteship untuk satu pesanan: membuat resi dan meminta kurir datang ke gudang (memotong saldo Biteship). */
/* Titik pin pembeli yang dicatat bersama pesanan kurir instan (baris "Titik peta pembeli: lat,lng" di catatan admin). */
function titikPembeli(array $p): ?array {
    return preg_match('/Titik peta pembeli:\s*(-?[\d.]+\s*,\s*[\d.]+)/', (string)($p['catatan_admin'] ?? ''), $m) ? titikPeta($m[1]) : null;
}

function mintaPickup(PDO $pdo, int $id): void {
    $q = $pdo->prepare('SELECT * FROM pesanan WHERE id = ?');
    $q->execute([$id]);
    $p = $q->fetch();
    if (!$p) { pesanKilat('Pesanan tidak ditemukan.'); return; }
    if (!biteshipAktif()) { pesanKilat('Kunci Biteship belum diisi di secrets/config.php.'); return; }
    if ($p['biteship_id'] !== '') { pesanKilat('Kurir untuk pesanan ini sudah dipesan.'); return; }
    if ($p['kurir_kode'] === '' || $p['layanan_kode'] === '') { pesanKilat('Pesanan ini tidak memakai ongkir otomatis. Kirim manual seperti biasa.'); return; }
    if (!in_array($p['status'], ['dibayar', 'dikemas'], true)) { pesanKilat('Ubah status ke "Sudah dibayar" dulu setelah dana masuk.'); return; }
    if ($p['total_berat_gram'] === null) { pesanKilat('Berat kirim belum lengkap.'); return; }
    $g = pengaturan();
    foreach (['gudang_nama_pengirim' => 'nama pengirim', 'gudang_telepon' => 'nomor HP pengirim', 'gudang_alamat' => 'alamat gudang', 'gudang_kode_pos' => 'kode pos gudang'] as $k => $nama) {
        if (trim((string)($g[$k] ?? '')) === '') { pesanKilat('Isi ' . $nama . ' di menu Gudang dulu.'); return; }
    }
    $alamatAsal = implode(', ', array_filter([$g['gudang_alamat'], $g['gudang_kelurahan'] ?? '', $g['gudang_kecamatan'] ?? '', $g['gudang_kota'] ?? '', $g['gudang_provinsi'] ?? '']));
    $titikAsal = titikPeta((string)($g['gudang_koordinat'] ?? ''));
    $titikTujuan = titikPembeli($p);
    if (in_array($p['kurir_kode'], KURIR_INSTAN, true) && (!$titikAsal || !$titikTujuan)) {
        pesanKilat(!$titikAsal ? 'Kurir instan butuh titik gudang. Isi titik gudang di menu Gudang dulu.' : 'Titik peta pembeli tidak ada di catatan admin. Tulis "Titik peta pembeli: lat,lng" lalu simpan.');
        return;
    }
    $koordinat = ($titikAsal && $titikTujuan) ? [
        'origin_coordinate' => ['latitude' => $titikAsal[0], 'longitude' => $titikAsal[1]],
        'destination_coordinate' => ['latitude' => $titikTujuan[0], 'longitude' => $titikTujuan[1]],
    ] : [];
    [$kode, $hasil] = biteship('POST', '/v1/orders', $koordinat + [
        'origin_contact_name' => $g['gudang_nama_pengirim'],
        'origin_contact_phone' => $g['gudang_telepon'],
        'origin_address' => $alamatAsal,
        'origin_postal_code' => (int)$g['gudang_kode_pos'],
        'origin_note' => mb_substr((string)($g['gudang_titik_peta'] ?? ''), 0, 200),
        'destination_contact_name' => $p['nama_penerima'],
        'destination_contact_phone' => $p['telepon'],
        'destination_address' => $p['alamat'] . ', Kec. ' . $p['kecamatan'] . ', ' . $p['kota'],
        'destination_postal_code' => (int)$p['kode_pos'],
        'destination_note' => mb_substr((string)($p['catatan'] ?? ''), 0, 200),
        'courier_company' => $p['kurir_kode'],
        'courier_type' => $p['layanan_kode'],
        'delivery_type' => 'now',
        'reference_id' => $p['kode'],
        'items' => [['name' => 'Paket ' . $p['kode'], 'value' => max(1, (int)$p['subtotal']), 'quantity' => 1, 'weight' => (int)$p['total_berat_gram']]],
    ]);
    if ($kode !== 200 || empty($hasil['id'])) {
        pesanKilat('Biteship menolak: ' . mb_substr((string)($hasil['error'] ?? ('HTTP ' . $kode)), 0, 200));
        return;
    }
    $resi = mb_substr((string)($hasil['courier']['waybill_id'] ?? ''), 0, 60);
    $pdo->prepare("UPDATE pesanan SET biteship_id = ?, resi = ?, status = 'dikemas' WHERE id = ?")
        ->execute([mb_substr((string)$hasil['id'], 0, 60), $resi, $id]);
    pesanKilat('Kurir sudah dipesan' . ($resi !== '' ? ', resi ' . $resi : '') . '. Siapkan paketnya untuk diambil.');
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
    <?php if ($tp = titikPembeli($p)): ?><p class="kecil">Titik peta pembeli: <a href="https://www.openstreetmap.org/?mlat=<?= e((string)$tp[0]) ?>&amp;mlon=<?= e((string)$tp[1]) ?>#map=17/<?= e((string)$tp[0]) ?>/<?= e((string)$tp[1]) ?>" target="_blank" rel="noopener">lihat di peta</a></p><?php endif ?>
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
    <h2 class="judul-rincian">Rincian pembayaran</h2>
    <table class="rincian">
      <tr><td>Subtotal pesanan (<?= number_format((int)array_sum(array_column($item, 'qty')), 0, ',', '.') ?> barang)</td><td class="kanan"><?= rp($p['subtotal']) ?></td></tr>
      <tr><td>Subtotal pengiriman<br><span class="kecil"><?= e($p['kurir']) ?></span></td><td class="kanan"><?= $p['ongkir'] === null ? '<span class="abu">belum diisi</span>' : rp($p['ongkir']) ?></td></tr>
      <?php if ((int)$p['potongan']): ?><tr><td>Voucher diskon</td><td class="kanan">−<?= rp($p['potongan']) ?></td></tr><?php endif ?>
      <tr><td><strong><?= $p['ongkir'] === null ? 'Total sementara' : 'Total pembayaran' ?></strong></td><td class="kanan"><strong><?= rp($total) ?></strong></td></tr>
    </table>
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

<?php if ($p['kurir_kode'] !== ''): ?>
<section class="panel">
  <h2>Kurir Biteship</h2>
  <p>Layanan pilihan pembeli: <strong><?= e($p['kurir']) ?></strong><?= $p['ongkir'] !== null ? ' · ongkir ' . rp($p['ongkir']) : '' ?></p>
  <?php if ($p['biteship_id'] !== ''): ?>
    <p>Kurir sudah dipesan. Resi: <strong><?= e($p['resi'] ?: 'menunggu dari kurir') ?></strong></p>
  <?php elseif (!biteshipAktif()): ?>
    <p class="kecil">Kunci Biteship belum diisi, jadi kurir dipesan manual.</p>
  <?php else: ?>
    <?php if (str_starts_with((string)(konfig()['BITESHIP_API_KEY'] ?? ''), 'biteship_test.')): ?><p class="kecil">Mode uji: resi palsu dan kurir tidak datang.</p><?php endif ?>
    <form method="post" onsubmit="return confirm('Pesan kurir sekarang? Ongkir dipotong dari saldo Biteship dan kurir datang ke gudang.')">
      <?= kolomCsrf() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="aksi" value="pickup">
      <button type="submit">Pesan kurir (pickup)</button>
      <span class="kecil">Hanya setelah dana masuk dan paket siap.</span>
    </form>
  <?php endif ?>
</section>
<?php endif ?>
<?php kaki();
