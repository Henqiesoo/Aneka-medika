# Petunjuk mengisi data toko Aneka Medica

Aturan utama: **yang kosong dibiarkan kosong.** Jangan mengarang angka terjual, rating, ulasan, harga, atau nomor izin.

## Di mana mengganti apa

| Yang diganti | File | Catatan |
|---|---|---|
| Nomor WA, alamat, jam balas, IG/FB/YT toko, rekening, QRIS, voucher, nomor izin edar, kebijakan retur/garansi, chat AI | `config.js` | Satu-satunya file untuk data toko. Isian kosong = tidak tampil. |
| Link video IG/FB/YT per barang, sembunyikan barang | `data/tambahan.csv` | Satu baris per barang. Lihat bawah. |
| Harga, varian, terjual, rating, ulasan, foto dari Shopee | `aneka-medica-210.json` (ekspor Shopee) | Lalu jalankan `python3 tools/bangun_data.py`. |
| Label pilihan varian, nama dan urutan varian | `data/varian_rapi.csv` | Kolom `varian`: `lama=baru|lama=baru`, urutan tulis = urutan tampil. |
| Barang lama yang tidak ada di Shopee | `produk.csv` | Hanya dipakai untuk barang yang belum cocok dengan Shopee. |

Setelah mengubah `aneka-medica-210.json`, `produk.csv`, atau `data/tambahan.csv`, jalankan:

```
python3 tools/bangun_data.py     # membuat ulang data/produk.json
python3 tools/cek.py             # memeriksa data, nomor WA tertanam, dan API key yang salah tempat
```

## data/tambahan.csv

Kolom: `kode,ig,fb,yt,tampil,catatan`

- `kode`: angka "Kode" yang tampil di bawah nama barang.
- `ig`, `fb`, `yt`: link video **lengkap** (harus diawali `https://`). Tombol video muncul hanya bila diisi.
- `tampil`: isi `arsip` untuk menyembunyikan barang tapi datanya tetap disimpan, isi `tidak` untuk membuangnya dari data. Kosong atau `ya` = tampil.
- `catatan`: bebas, tidak tampil di situs.

Contoh:

```
kode,ig,fb,yt,tampil,catatan
1,https://www.instagram.com/reel/XXXXXXXXXXX/,https://www.facebook.com/watch/?v=123456,,ya,video unboxing
85,,,,tidak,stok habis
```

## Voucher

Di `config.js` bagian `voucher`:

- `aktif: true` untuk menyalakan. `jenis` = `"persen"` atau `"nominal"`, `nilai` = angka, `maksPotongan` = batas rupiah, `minBelanja` = minimal belanja, `berlakuSampai` = `"2027-03-31"`.
- Kode umum (boleh diketahui semua orang): isi `kodePublik: ["PINDAH5"]`.
- Kode per pembeli: **jangan** tulis kodenya. Tulis hash SHA-256-nya di `kodeHash`. Cara membuat hash (kode dalam HURUF BESAR):
  `printf 'SHP-7K3Q-9M2X' | sha256sum`
- Penting: pengecekan di browser tidak bisa membuat kode sekali-pakai. Penjual tetap mengecek kode di WhatsApp. Kode sekali-pakai yang sungguhan butuh server (rencana tahap berikutnya).
- Bagikan kode lewat Instagram, Facebook, status WhatsApp, atau pelanggan lama. **Jangan** lewat chat atau paket Shopee: aturan marketplace umumnya melarang mengarahkan pembeli bertransaksi di luar platform. Periksa aturan terbaru sebelum membagikan.

## Nomor izin edar

Di `config.js` bagian `izinEdar`: `kode: "nomor"`, contoh `1: "AKL 20101234567"`. Barang tanpa nomor tidak menampilkan klaim izin apa pun. Bila owner ingin barang tanpa nomor izin disembunyikan, ubah `sembunyikanTanpaIzin: true`.

## Menyimpan rahasia

Kata sandi dan API key **tidak boleh** ada di repo atau di `config.js`. Chat AI memakai file `secrets/config.php` di server (lihat `PANDUAN_HOSTINGER.md`).

## Setelah pindah ke Hostinger

Di Hostinger, harga, stok habis, tampil/sembunyi, berat, ukuran, nomor izin edar, dan link video per barang diubah lewat halaman admin (`/admin`), bukan lewat file di atas. Lihat `PANDUAN_HOSTINGER.md`.
