<?php
// CONTOH. Salin file ini menjadi  config.php  di folder "secrets" yang berada DI LUAR public_html
// (satu tingkat di atas public_html di Hostinger), lalu isi nilainya lewat File Manager hPanel.
// JANGAN pernah mengunggah config.php ke GitHub dan JANGAN kirim isinya lewat chat.
return [
    'AI_PROVIDER'       => 'gemini',                 // 'gemini' atau 'anthropic'
    'GEMINI_API_KEY'    => '',                       // dari Google AI Studio (isi di server saja)
    'GEMINI_MODEL'      => 'gemini-3.5-flash-lite',  // cek nama model terbaru di dokumentasi Google
    'ANTHROPIC_API_KEY' => '',                       // dari console Anthropic (isi di server saja)
    'ANTHROPIC_MODEL'   => 'claude-haiku-5-5',
    'ALLOWED_ORIGIN'    => 'https://NAMADOMAIN.com', // alamat situs resmi, tanpa garis miring di akhir
    'BATAS_PER_IP_10MNT' => 20,
    'BATAS_PER_IP_HARI'  => 150,
    'BATAS_GLOBAL_HARI'  => 300,                     // lewat batas ini chat dialihkan ke WhatsApp
];
