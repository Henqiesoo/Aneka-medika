# Memasang toko di Hostinger (PHP + MySQL)

Versi ini memakai database MySQL di Hostinger:

- daftar barang dibaca dari database, jadi harga, stok habis, dan berat bisa diubah lewat halaman admin;
- setiap pesanan dicatat dulu (kode berurutan `AM-261218-0001`), baru pembeli diarahkan ke WhatsApp seperti sebelumnya;
- harga dan berat pesanan dihitung server dari database, bukan dari browser pembeli;
- admin di `/admin`: daftar pesanan (status, ongkir, resi), ubah barang, impor berat dari tabel isian, alamat gudang.

Kalau database belum siap atau error, etalase otomatis kembali membaca `data/produk.json` dan pesanan tetap terkirim ke WhatsApp (tanpa tercatat). Jadi toko tidak mati karena database.

Paket Hostinger apa pun yang punya PHP 8.1+ dan MySQL bisa (Premium/Business Web Hosting sudah cukup).

## 1. Buat database

1. hPanel → **Databases** → **Management**.
2. Isi nama database (mis. `aneka`) dan nama pengguna (mis. `aneka`), buat kata sandi yang kuat, klik **Create**.
   Hostinger menambahkan kode akun di depannya, jadi hasilnya seperti `u123456789_aneka`. Catat ketiganya.
3. Klik **Enter phpMyAdmin** pada database itu → tab **Import** → pilih `sql/aneka_medica.sql` dari repo ini → **Import**.
   Hasilnya: 243 barang dan 323 varian, tabel pesanan masih kosong.
   Alamat gudang sengaja tidak disimpan di repo karena repo ini publik. Isi lewat admin → **Gudang**, atau pakai file SQL yang dibuat dengan `--gudang` (lihat catatan pengembang).

> `aneka_medica.sql` menghapus tabel lama sebelum membuat yang baru. Impor **sekali saja** di awal. Kalau diimpor lagi setelah toko berjalan, semua pesanan hilang.

## 2. Unggah file situs

hPanel → **Files** → **File Manager** → buka `public_html`, lalu unggah:

```
index.html  app.js  config.js  kebijakan.html  logo.jpg  .htaccess
api/        admin/  data/      catalog/
```

Tidak perlu diunggah: `sql/`, `tools/`, `catalog-asli/`, `secrets/`, `aneka-medica-210.json`, `produk.csv`, `*.md`, `vercel.json`, `.vercelignore`.
(Kalau ikut terunggah, `.htaccess` memblokirnya dari pengunjung, tapi lebih rapi tidak diunggah.)

Cara lain: hPanel → **Advanced** → **Git** bisa menarik repo langsung, tapi seluruh isi repo ikut masuk ke `public_html`. File Manager lebih aman untuk awal.

## 3. Isi file rahasia (di luar public_html)

1. Di File Manager, naik satu tingkat dari `public_html` (folder `domains/NAMADOMAIN/` atau folder utama akun, tergantung paket). Buat folder `secrets` **sejajar** dengan `public_html`:
   ```
   secrets/config.php      ← di sini
   public_html/index.html
   public_html/api/...
   ```
2. Salin isi `secrets/config.contoh.php` dari repo menjadi `secrets/config.php`, lalu isi:
   - `DB_NAME`, `DB_USER`, `DB_PASS` dari langkah 1 (`DB_HOST` tetap `localhost`);
   - `ALLOWED_ORIGIN`: alamat situs, mis. `https://anekamedica.id` (tanpa `/` di akhir). Pesanan dari alamat lain ditolak.
3. Simpan. Jangan kirim isi file ini lewat chat, dan jangan unggah ke GitHub.

## 4. Atur kata sandi admin

1. Buka `https://NAMADOMAIN/admin/` → halaman meminta kata sandi baru (minimal 10 karakter).
2. Halaman menampilkan satu baris `'ADMIN_PASSWORD_HASH' => '...'`. Tempel baris itu ke `secrets/config.php` (ganti baris yang kosong), simpan.
3. Buka `/admin/` lagi, masuk dengan nama pengguna `admin` (atau isi `ADMIN_USER`) dan kata sandi tadi.

Yang disimpan hanya kode acak dari kata sandi, bukan kata sandinya. Lupa kata sandi: kosongkan lagi `ADMIN_PASSWORD_HASH`, ulangi langkah ini.
Login salah 5 kali dalam 15 menit akan dikunci sementara.

## 5. Berat barang dan alamat gudang

Berat 213 barang sudah terisi: dari halaman Tokopedia toko (ANEKA MEDICA 1 dan 2) dan dari owner, 19 Des 2026. 30 barang masih kosong. Ke-30 barang itu diarsipkan: tetap ada di database tetapi tidak tampil di etalase dan tidak disebut asisten AI. Untuk menampilkannya lagi, buka /admin > Barang > filter "Tersembunyi", isi beratnya, lalu centang "Tampil di etalase". Dua cara mengisinya:

- **Sekaligus:** owner mengisi file *Isian berat barang dan alamat gudang - Aneka Medica.xlsx*. Buka sheet **Berat barang** → simpan sebagai CSV (Excel: Save As → CSV; Google Sheets: File → Download → CSV) → admin → **Impor berat** → unggah. Sel berat yang kosong dilewati, jadi bisa diimpor bertahap.
- **Satu per satu:** admin → **Barang** → klik nama barang → isi berat dan ukuran.

Alamat gudang diisi di admin → **Gudang**. Berat dan alamat ini nanti dipakai untuk cek ongkir otomatis (RajaOngkir/Biteship/API ekspedisi). Selama belum diisi, total berat pesanan tampil "belum lengkap" dan ongkir tetap dibalas penjual lewat WhatsApp.

## 6. Saat tayang resmi

- hPanel → **Security** → **SSL**: pasang SSL gratis, lalu nyalakan **Force HTTPS** (atau buka komentar dua baris HTTPS di `.htaccess`).
- Hapus baris `<meta name="robots" content="noindex, nofollow">` di `index.html` dan `kebijakan.html`.
- Isi `config.js`: nomor WA resmi, rekening bank (owner tidak memakai QRIS), alamat, jam balas, izin.

## 7. Tes sebelum tayang

1. `https://NAMADOMAIN/api/produk.php` → harus muncul teks data barang (bukan error).
2. Pesan satu barang dari etalase sampai WhatsApp terbuka. Kode pesanan harus berbentuk `AM-yymmdd-0001` (4 angka di belakang). Kalau yang muncul `AM-yymmdd-153012QX`, berarti pesanan **tidak** tercatat: periksa `secrets/config.php` dan `ALLOWED_ORIGIN`.
3. Buka admin → Pesanan: pesanan tadi ada. Ubah status ke **Batal** supaya tidak tercampur.
4. Ubah harga satu barang di admin, tunggu 1 menit, muat ulang etalase: harga ikut berubah.
5. Buka `https://NAMADOMAIN/sql/aneka_medica.sql` dan `https://NAMADOMAIN/api/inti.php`: harus ditolak (403/404).
6. Coba di HP Android dan iPhone sungguhan.

## Chat AI (opsional, tetap sama)

Isi `GEMINI_API_KEY` atau `ANTHROPIC_API_KEY` di `secrets/config.php`. Atur anggaran bulanan di konsol penyedia AI. Uji: tanya hal medis (harus ditolak), tanya harga barang (harus sesuai katalog).

## Catatan untuk pengembang

- Struktur tabel: `sql/skema.sql`. File impor dibuat ulang dengan `python3 tools/buat_sql.py` dari `data/produk.json` dan berat di `data/berat.csv`.
- Alamat gudang: simpan di file JSON di luar repo (kunci sama dengan tabel `pengaturan`, mis. `gudang_alamat`), lalu `python3 tools/buat_sql.py --gudang /path/gudang.json --keluar /path/aneka_medica.sql`. Jangan commit file itu.
- Setelah toko berjalan, database adalah sumber data. `tools/bangun_data.py` dan `data/produk.json` hanya untuk staging (Vercel/Netlify) dan cadangan bila database mati; perubahan di admin tidak kembali ke file JSON.
- `config.js` → `database: "auto"`: di Hostinger memakai database, di `*.vercel.app` / `*.netlify.app` / localhost tetap memakai JSON.
- Belum ada di admin: menambah barang baru dan menambah/menghapus varian (sementara lewat phpMyAdmin).

## Ongkir otomatis dan pickup kurir (Biteship)

Tanpa kunci Biteship, situs tetap berjalan seperti biasa: ongkir dikonfirmasi penjual lewat WhatsApp.

Setelah kunci diisi:
- Pembeli mengisi kode pos, menekan **Cek ongkir**, lalu memilih kurir. Harga dihitung server dari berat barang
  di database dan alamat gudang (menu Gudang di admin), lalu disimpan sebagai kutipan selama 2 jam.
  Pesan WhatsApp sudah berisi ongkir dan total bayar.
- Barang yang beratnya belum diisi, atau kode pos yang tidak terlayani, otomatis kembali ke cara lama.
- Di admin, pesanan dengan status **Sudah dibayar** punya tombol **Pesan kurir (pickup)**. Tombol ini membuat
  resi dan meminta kurir datang ke gudang. Ongkir dipotong dari saldo Biteship. Isi dulu nama pengirim dan
  nomor HP pengirim di menu Gudang.

Pemasangan:
1. Jalankan `sql/migrasi-002-biteship.sql` sekali di phpMyAdmin (database yang sudah berjalan).
2. Unggah `api/inti.php`, `api/keranjang.php`, `api/ongkir.php`, `api/pesanan.php`, `admin/pesanan.php`, `app.js`, `index.html`.
3. Tambahkan dua baris ini ke `secrets/config.php` (lihat `secrets/config.contoh.php`):
   `'BITESHIP_API_KEY' => 'biteship_test.…',` dan `'BITESHIP_KURIR' => 'jne,jnt,sicepat,anteraja,pos,tiki',`
4. Uji dulu dengan kunci **biteship_test.** (mode uji: resi palsu, kurir tidak datang). Setelah lolos, minta
   aktivasi Order API di dashboard Biteship, lalu ganti ke kunci **biteship_live.**
5. Kalau cek ongkir selalu gagal, coba kurangi daftar `BITESHIP_KURIR`; kode kurir yang tidak dikenal Biteship bisa
   membuat permintaan ditolak.

## Harga grosir dan nomor izin edar

- Harga grosir diubah di `/admin` > Barang > pilih barang: satu tingkat per baris, contoh `1000 = 3400`. Hanya untuk barang tanpa varian. Barang dengan harga grosir bisa dipesan sampai 10.000 pcs, barang lain sampai 999 pcs.
- Database yang sudah hidup sebelum 22 Des 2026 perlu `sql/migrasi-004-grosir.sql` sekali saja.
- Data awal: `data/grosir.csv` dan `data/izin_edar.csv` (nomor dari deskripsi barang di toko Shopee, belum dicocokkan dengan data Kemenkes).

Setiap kali `app.js` diganti di server, naikkan juga angka `?v=` pada baris `<script src="/app.js?v=...">` di `index.html`, supaya browser pembeli tidak memakai versi lama.
