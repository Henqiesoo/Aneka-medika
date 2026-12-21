<?php
// CONTOH. Salin file ini menjadi  config.php  di folder "secrets" yang berada DI LUAR public_html
// (sejajar dengan public_html di Hostinger), lalu isi nilainya lewat File Manager hPanel.
// JANGAN pernah mengunggah config.php ke GitHub dan JANGAN kirim isinya lewat chat.
return [
    // Database MySQL (dibuat di hPanel > Databases > Management). Di Hostinger nama database dan
    // nama pengguna selalu diawali kode akun, misalnya u123456789_aneka.
    'DB_HOST'           => 'localhost',
    'DB_NAME'           => '',
    'DB_USER'           => '',
    'DB_PASS'           => '',

    // Admin (/admin). ADMIN_PASSWORD_HASH dibuatkan oleh halaman /admin/masuk.php saat pertama dibuka.
    'ADMIN_USER'          => 'admin',
    'ADMIN_PASSWORD_HASH' => '',

    // Alamat situs resmi, tanpa garis miring di akhir. Pesanan dan chat dari alamat lain ditolak.
    'ALLOWED_ORIGIN'    => 'https://anekamedica.id',

    // Ongkir otomatis Biteship (opsional). Kosong = ongkir dikonfirmasi penjual lewat WhatsApp seperti biasa.
    // Kunci dibuat di dashboard Biteship: menu Integration > API Key. Awalan biteship_test. untuk uji coba,
    // biteship_live. untuk sungguhan (order sungguhan memotong saldo Biteship).
    'BITESHIP_API_KEY'  => '',
    'BITESHIP_KURIR'    => 'jne,jnt,sicepat,anteraja,pos,tiki',   // kode kurir Biteship, dipisah koma

    // Chat asisten AI (opsional)
    'AI_PROVIDER'       => 'gemini',                 // 'gemini' atau 'anthropic'
    'GEMINI_API_KEY'    => '',                       // dari Google AI Studio (isi di server saja)
    'GEMINI_MODEL'      => 'gemini-3.5-flash-lite',  // cek nama model terbaru di dokumentasi Google
    'ANTHROPIC_API_KEY' => '',                       // dari console Anthropic (isi di server saja)
    'ANTHROPIC_MODEL'   => 'claude-haiku-5-5',
    'BATAS_PER_IP_10MNT' => 20,
    'BATAS_PER_IP_HARI'  => 150,
    'BATAS_GLOBAL_HARI'  => 300,                     // lewat batas ini chat dialihkan ke WhatsApp
];
