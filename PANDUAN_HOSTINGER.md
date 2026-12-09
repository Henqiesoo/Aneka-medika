# Memasang di Hostinger (ringkas)

Situs ini statis (HTML + JS + data JSON), jadi paket hosting Hostinger apa pun bisa menampilkannya. **Chat asisten AI** adalah satu-satunya bagian yang butuh PHP (`api/chat.php`); tanpa itu, tombol chat tidak tampil.

## 1. Unggah
Unggah isi repo ini ke `public_html` (File Manager hPanel atau Git deploy bila tersedia di paketnya). Folder yang dipakai situs: `index.html`, `app.js`, `config.js`, `kebijakan.html`, `logo.jpg`, `data/`, `catalog/`, `api/`.
Tidak perlu diunggah: `tools/`, `catalog-asli/`, `aneka-medica-210.json`, `BRIEF_TOKO_ONLINE.md`, `produk.csv`, `vercel.json`.

## 2. Saat tayang resmi
- Hapus baris `<meta name="robots" content="noindex, nofollow">` di `index.html` dan `kebijakan.html`.
- Aktifkan SSL gratis di hPanel dan paksa HTTPS.
- Isi `config.js`: nomor WA resmi, rekening/QRIS, alamat, jam balas, izin.

## 3. Chat AI (opsional)
1. Buat folder `secrets` **di luar** `public_html` (satu tingkat di atasnya).
2. Salin `secrets/config.contoh.php` menjadi `secrets/config.php` lewat File Manager, isi API key **langsung di sana** (jangan kirim ke chat atau GitHub), dan isi `ALLOWED_ORIGIN` dengan alamat situs resmi.
3. Di `config.js` isi `chat: { endpoint: "/api/chat.php" }`.
4. Atur anggaran bulanan di konsol penyedia AI, dan pantau pemakaiannya.
5. Uji: tanyakan hal medis (harus ditolak), tanya harga barang (harus sesuai katalog), kirim 25 pesan cepat (harus kena batas).

## 4. Tes sebelum tayang
- Buka di HP Android dan iPhone sungguhan.
- Jalankan `python3 tools/cek.py`.
- Coba pesan dari awal sampai tombol kirim WhatsApp, dan tombol kirim bukti transfer.
