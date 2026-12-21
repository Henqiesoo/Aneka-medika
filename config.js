/* =====================================================================
   CONFIG TOKO ANEKA MEDICA — SATU-SATUNYA FILE UNTUK MENGGANTI DATA TOKO
   Ubah nilai di bawah, simpan, selesai. Tidak perlu menyentuh index.html atau app.js.

   Aturan:
   - Isian KOSONG ("" atau [] atau {}) = bagian itu TIDAK tampil di situs. Jangan diisi karangan.
   - Jangan menaruh kata sandi, API key, atau token di file ini. File ini terbaca semua pengunjung.
   - Link video IG/FB/YT per barang tidak di sini, tetapi di data/tambahan.csv.
   ===================================================================== */
window.TOKO = {

  /* ---------- Identitas ---------- */
  nama: "Aneka Medica",          // nama resmi belum dikonfirmasi owner (Medica atau Medika?)
  kota: "Jakarta Utara",
  alamat: "",                    // alamat lengkap toko
  jamBalas: "",                  // contoh: "Senin–Sabtu 08.00–17.00 WIB"
  izinToko: "",                  // NIB / izin PAK / izin toko alat kesehatan
  rating: "4,9 di Shopee",       // rating toko di Shopee (dari Ko, 21 Des 2026)
  tampilRatingBarang: false,     // false = bintang per barang disembunyikan (data tetap disimpan); true = tampilkan lagi

  /* ---------- WhatsApp ---------- */
  /* Format 62xxxxxxxxxx: tanpa +, tanpa spasi, tanpa 0 di depan.
     Nomor ini SEMENTARA (nomor Ko untuk uji coba). Ganti dengan nomor resmi toko di sini saja. */
  wa: "6285284202121",

  /* ---------- Media sosial (link profil toko) ---------- */
  instagram: "",
  facebook: "",
  youtube: "",

  /* ---------- Pembayaran: transfer bank (owner tidak memakai QRIS) ----------
     Isi nomor rekening resmi atas nama toko/owner. Bila kosong, pembeli diberi tahu
     bahwa nomor rekening dikirim penjual lewat WhatsApp resmi. */
  rekening: [
    /* contoh isian (hapus tanda komentar bila sudah ada datanya):
    { bank: "BCA", noRek: "1234567890", atasNama: "NAMA PEMILIK REKENING" },
    */
  ],
  qris: {
    gambar: "",                  // contoh: "/qris.png" (unggah gambar QRIS ke folder utama repo)
    atasNama: ""
  },

  /* ---------- Voucher "pindah dari Shopee" ----------
     Selama aktif:false, kolom voucher tampil "belum aktif" dan tidak ada potongan.
     PENTING: pengecekan di browser TIDAK bisa membuat kode sekali-pakai. Penjual tetap
     mengecek kode di WhatsApp dan boleh menolaknya. Untuk kode per-pembeli, simpan hanya
     hash SHA-256 di kodeHash (cara membuat hash: lihat data/PETUNJUK_ISI.md). */
  voucher: {
    aktif: false,
    jenis: "persen",             // "persen" atau "nominal"
    nilai: 0,                    // persen (mis. 5) atau rupiah (mis. 20000)
    maksPotongan: 0,             // batas potongan dalam rupiah (0 = tanpa batas)
    minBelanja: 0,               // minimal belanja dalam rupiah
    berlakuSampai: "",           // "2027-03-31" (kosong = tanpa batas waktu)
    kodePublik: [],              // kode umum yang boleh diketahui semua orang, mis. ["PINDAH5"]
    kodeHash: [],                // hash SHA-256 (huruf kecil) dari kode per-pembeli (dalam HURUF BESAR)
    catatan: ""                  // teks pendek di bawah kolom voucher, mis. "Khusus pembeli Shopee"
  },

  /* ---------- Nomor izin edar alat kesehatan ----------
     Isi dengan kode barang (angka di bawah nama barang) -> nomor izin edar Kemenkes.
     Contoh: 1: "AKL 20101234567", 3: "AKD 12345678901"
     Barang tanpa nomor: nomor tidak ditampilkan (dan TIDAK ada klaim izin). */
  izinEdar: {
  },
  /* true = barang yang belum punya nomor izin edar di atas disembunyikan dari etalase.
     Brief toko menyarankan ini untuk alat kesehatan; saat ini false karena owner belum mengirim datanya. */
  sembunyikanTanpaIzin: false,

  /* ---------- Pengiriman ---------- */
  kurir: ["J&T Express", "JNE", "SiCepat", "TIKI", "POS Indonesia"],
  /* Link lacak resi. Alamat-alamat ini dari brief dan BELUM diperiksa aktif atau tidaknya. */
  linkLacak: {
    "JNE": "https://www.jne.co.id/tracking-package",
    "J&T Express": "https://jet.co.id/track",
    "SiCepat": "https://www.sicepat.com/checkAwb",
    "POS Indonesia": "https://www.posindonesia.co.id/id/tracking",
    "TIKI": "https://tiki.id/id/tracking"
  },
  linkCekOngkir: "",             // link cek ongkir (kosong = tidak tampil; ongkir dikonfirmasi penjual)

  /* ---------- Kebijakan (isi hanya yang benar-benar berlaku di toko) ---------- */
  kebijakan: {
    retur: "",                   // contoh: "Retur maksimal 2 hari setelah barang diterima bila ..."
    garansi: ""                  // contoh: "Garansi resmi Littmann sesuai ketentuan pabrik."
  },
  layaniInvoice: false,          // true = tampilkan opsi "Perlu invoice"

  /* ---------- Chat asisten AI ----------
     Server chat: api/chat.js (Vercel, key di Environment Variable GEMINI_API_KEY) atau
     api/chat.php (Hostinger, key di secrets/config.php). API key TIDAK PERNAH ditulis di sini. */
  chat: {
    endpoint: "auto"             // "auto" = pilih otomatis (Vercel: /api/chat, Hostinger: /api/chat.php). "" = matikan chat
  },

  /* ---------- Database toko (Hostinger: PHP + MySQL) ----------
     "auto" = di Hostinger barang dibaca dari database dan setiap pesanan dicatat (admin di /admin);
     di Vercel/Netlify tetap memakai data/produk.json tanpa pencatatan. false = selalu tanpa database. */
  database: "auto"
};
