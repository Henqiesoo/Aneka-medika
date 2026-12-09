<?php
declare(strict_types=1);
/*
 * api/chat.php - proxy chat asisten AI untuk Aneka Medica (jalan di hosting PHP, mis. Hostinger).
 * API key TIDAK ada di file ini: dibaca dari ../../secrets/config.php (di luar public_html).
 * Browser hanya mengirim pesan; key tidak pernah sampai ke browser.
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function keluar(int $kode, array $isi): void { http_response_code($kode); echo json_encode($isi, JSON_UNESCAPED_UNICODE); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') keluar(405, ['error' => 'metode']);

$lokasiCfg = __DIR__ . '/../../secrets/config.php';
if (!is_file($lokasiCfg)) keluar(503, ['error' => 'belum dikonfigurasi']);
$cfg = require $lokasiCfg;

// 1) Asal permintaan harus situs sendiri
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$izin = rtrim((string)($cfg['ALLOWED_ORIGIN'] ?? ''), '/');
if ($izin === '' || $origin === '' || rtrim($origin, '/') !== $izin) keluar(403, ['error' => 'asal tidak diizinkan']);

// 2) Batas pemakaian (per IP dan global) - berkas di ../../storage/ratelimit (di luar public_html)
$dirBatas = __DIR__ . '/../../storage/ratelimit';
if (!is_dir($dirBatas)) @mkdir($dirBatas, 0700, true);
function hitung(string $berkas, int $jendela, int $maks): bool {
    $sekarang = time();
    $fh = @fopen($berkas, 'c+');
    if (!$fh) return true; // tidak bisa menulis: jangan blokir, tapi batas global tetap diperiksa lewat berkas lain
    flock($fh, LOCK_EX);
    $isi = stream_get_contents($fh);
    $waktu = $isi === '' ? [] : array_map('intval', explode(',', $isi));
    $waktu = array_values(array_filter($waktu, fn($t) => $t > $sekarang - $jendela));
    $boleh = count($waktu) < $maks;
    if ($boleh) $waktu[] = $sekarang;
    ftruncate($fh, 0); rewind($fh); fwrite($fh, implode(',', $waktu)); flock($fh, LOCK_UN); fclose($fh);
    return $boleh;
}
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($cfg['ALLOWED_ORIGIN'] ?? ''));
$ok = hitung("$dirBatas/ip10_$ip", 600, (int)($cfg['BATAS_PER_IP_10MNT'] ?? 20))
   && hitung("$dirBatas/iphari_$ip", 86400, (int)($cfg['BATAS_PER_IP_HARI'] ?? 150))
   && hitung("$dirBatas/global", 86400, (int)($cfg['BATAS_GLOBAL_HARI'] ?? 300));
if (!$ok) keluar(429, ['error' => 'batas pemakaian']);

// 3) Validasi masukan
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
$pesan = trim((string)($in['pesan'] ?? ''));
if ($pesan === '' || mb_strlen($pesan) > 500) keluar(400, ['error' => 'pesan tidak valid']);
$riwayat = [];
foreach (array_slice((array)($in['riwayat'] ?? []), -8) as $r) {
    $peran = ($r['peran'] ?? '') === 'model' ? 'model' : 'user';
    $teks = mb_substr(trim((string)($r['teks'] ?? '')), 0, 500);
    if ($teks !== '') $riwayat[] = ['peran' => $peran, 'teks' => $teks];
}

// 4) Katalog ringkas dari data/produk.json
$katalog = '';
$dataFile = __DIR__ . '/../data/produk.json';
if (is_file($dataFile)) {
    $d = json_decode((string)file_get_contents($dataFile), true);
    foreach (($d['produk'] ?? []) as $p) {
        $harga = 'Rp' . number_format((int)$p['harga'], 0, ',', '.') . (!empty($p['hargaMaks']) ? '-Rp' . number_format((int)$p['hargaMaks'], 0, ',', '.') : '');
        $varian = '';
        if (!empty($p['varian'])) {
            $nama = array_map(fn($v) => $v['nama'] . (!empty($v['habis']) ? '(habis)' : ''), array_slice($p['varian'], 0, 12));
            $varian = ' | varian: ' . implode(', ', $nama);
        }
        $katalog .= '[' . $p['kode'] . '] ' . $p['nama'] . ' | ' . $p['kategori'] . ' | ' . $harga . ($p['habis'] ? ' | HABIS' : '') . $varian . "\n";
    }
}
$sistem = (string)@file_get_contents(__DIR__ . '/prompt_sistem.txt') . "\n\nKATALOG (kode | nama | kategori | harga):\n" . $katalog;

// 5) Panggil penyedia AI
function panggil(string $url, array $header, array $badan): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $header, CURLOPT_POSTFIELDS => json_encode($badan, JSON_UNESCAPED_UNICODE)]);
    $res = curl_exec($ch);
    $kode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false || $kode < 200 || $kode >= 300) return null;
    $j = json_decode((string)$res, true);
    return is_array($j) ? $j : null;
}

$jawaban = '';
if (($cfg['AI_PROVIDER'] ?? 'gemini') === 'anthropic') {
    $pesanAi = [];
    foreach ($riwayat as $r) $pesanAi[] = ['role' => $r['peran'] === 'model' ? 'assistant' : 'user', 'content' => $r['teks']];
    $pesanAi[] = ['role' => 'user', 'content' => $pesan];
    $j = panggil('https://api.anthropic.com/v1/messages', [
        'Content-Type: application/json', 'x-api-key: ' . ($cfg['ANTHROPIC_API_KEY'] ?? ''), 'anthropic-version: 2023-06-01'
    ], ['model' => $cfg['ANTHROPIC_MODEL'] ?? 'claude-haiku-5-5', 'max_tokens' => 300, 'system' => $sistem, 'messages' => $pesanAi]);
    $jawaban = (string)($j['content'][0]['text'] ?? '');
} else {
    $isi = [];
    foreach ($riwayat as $r) $isi[] = ['role' => $r['peran'], 'parts' => [['text' => $r['teks']]]];
    $isi[] = ['role' => 'user', 'parts' => [['text' => $pesan]]];
    $model = preg_replace('/[^a-zA-Z0-9._-]/', '', (string)($cfg['GEMINI_MODEL'] ?? 'gemini-3.5-flash-lite'));
    $j = panggil("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent", [
        'Content-Type: application/json', 'x-goog-api-key: ' . ($cfg['GEMINI_API_KEY'] ?? '')
    ], ['systemInstruction' => ['parts' => [['text' => $sistem]]], 'contents' => $isi,
        'generationConfig' => ['maxOutputTokens' => 300, 'temperature' => 0.3]]);
    $jawaban = (string)($j['candidates'][0]['content']['parts'][0]['text'] ?? '');
}

// 6) Gagal atau kosong: balas ramah tanpa membocorkan detail teknis
if (trim($jawaban) === '') keluar(502, ['error' => 'asisten tidak tersedia']);
keluar(200, ['jawaban' => mb_substr(trim($jawaban), 0, 1200)]);
