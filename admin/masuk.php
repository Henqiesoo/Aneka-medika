<?php
declare(strict_types=1);
require __DIR__ . '/inti.php';

$cfg = konfig();
$hashTersimpan = (string)($cfg['ADMIN_PASSWORD_HASH'] ?? '');
$userTersimpan = (string)($cfg['ADMIN_USER'] ?? 'admin');
$galat = '';
$hashBaru = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    cekCsrf();
    if ($hashTersimpan === '') {
        // Belum ada kata sandi: halaman ini hanya membuatkan hash untuk ditempel ke secrets/config.php.
        $sandi = (string)($_POST['sandi_baru'] ?? '');
        if (mb_strlen($sandi) < 10) $galat = 'Kata sandi minimal 10 karakter.';
        else $hashBaru = password_hash($sandi, PASSWORD_DEFAULT);
    } else {
        try {
            $boleh = bolehLagi('login_' . hashIp(), 900, 5);
        } catch (Throwable $e) {
            error_log('admin/masuk.php: ' . $e->getMessage());
            $boleh = false;
            $galat = 'Database belum tersambung. Periksa DB_NAME, DB_USER, DB_PASS di secrets/config.php.';
        }
        if ($boleh) {
            $user = (string)($_POST['user'] ?? '');
            $sandi = (string)($_POST['sandi'] ?? '');
            if (hash_equals($userTersimpan, $user) && password_verify($sandi, $hashTersimpan)) {
                session_regenerate_id(true);
                $_SESSION['admin'] = $userTersimpan;
                $_SESSION['habis'] = time() + 2 * 3600;
                header('Location: index.php');
                exit;
            }
            $galat = 'Nama pengguna atau kata sandi salah.';
        } elseif ($galat === '') {
            $galat = 'Terlalu banyak percobaan. Tunggu 15 menit.';
        }
    }
}
?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title>Masuk · Admin Aneka Medica</title><link rel="stylesheet" href="gaya.css"></head>
<body class="halaman-masuk"><main class="kotak-masuk">
<h1>Admin Aneka Medica</h1>
<?php if ($galat): ?><p class="galat"><?= e($galat) ?></p><?php endif ?>
<?php if ($hashTersimpan === ''): ?>
  <?php if ($hashBaru): ?>
    <p>Salin baris di bawah ke <code>secrets/config.php</code> (lewat File Manager hPanel), simpan, lalu buka halaman ini lagi.</p>
    <textarea readonly rows="3" onclick="this.select()">'ADMIN_PASSWORD_HASH' => '<?= e($hashBaru) ?>',</textarea>
    <p class="kecil">Kata sandinya sendiri tidak disimpan di mana pun. Catat di tempat aman.</p>
  <?php else: ?>
    <p>Kata sandi admin belum diatur. Ketik kata sandi baru (minimal 10 karakter) untuk dibuatkan kodenya.</p>
    <form method="post"><?= kolomCsrf() ?>
      <label>Kata sandi baru <input type="password" name="sandi_baru" minlength="10" required autocomplete="new-password"></label>
      <button type="submit">Buat kode kata sandi</button>
    </form>
  <?php endif ?>
<?php else: ?>
  <form method="post"><?= kolomCsrf() ?>
    <label>Nama pengguna <input name="user" required autocomplete="username"></label>
    <label>Kata sandi <input type="password" name="sandi" required autocomplete="current-password"></label>
    <button type="submit">Masuk</button>
  </form>
<?php endif ?>
</main></body></html>
