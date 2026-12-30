"use strict";
/* =====================================================================
   app.js — etalase Aneka Medica.
   Pengaturan toko: config.js.  Data barang: data/produk.json (dibangun oleh tools/bangun_data.py).
   ===================================================================== */

const DEF = {
  nama: "Aneka Medica", kota: "", alamat: "", jamBalas: "", izinToko: "", rating: "", wa: "",
  instagram: "", facebook: "", youtube: "", rekening: [], qris: { gambar: "", atasNama: "" },
  voucher: { aktif: false, jenis: "persen", nilai: 0, maksPotongan: 0, minBelanja: 0, berlakuSampai: "", kodePublik: [], kodeHash: [], catatan: "" },
  izinEdar: {}, sembunyikanTanpaIzin: false,
  kurir: ["JNE", "J&T Express", "Gojek"], linkLacak: {}, linkCekOngkir: "",
  kebijakan: { retur: "", garansi: "" }, layaniInvoice: false, chat: { endpoint: "" }, database: false
};
const TOKO = Object.assign({}, DEF, window.TOKO || {});
TOKO.voucher = Object.assign({}, DEF.voucher, TOKO.voucher || {});
TOKO.qris = Object.assign({}, DEF.qris, TOKO.qris || {});
TOKO.kebijakan = Object.assign({}, DEF.kebijakan, TOKO.kebijakan || {});
TOKO.chat = Object.assign({}, DEF.chat, TOKO.chat || {});
/* endpoint "auto": Vercel memakai /api/chat (Node), hosting PHP (Hostinger) memakai /api/chat.php,
   Netlify belum punya server chat sehingga tombol chat disembunyikan */
if (TOKO.chat.endpoint === "auto") {
  const host = location.hostname;
  TOKO.chat.endpoint = /\.vercel\.app$/.test(host) ? "/api/asisten" : /\.netlify\.app$/.test(host) || host === "localhost" || host === "127.0.0.1" ? "" : "/api/chat.php";
}

/* database hanya ada di hosting PHP; Vercel dan Netlify tetap membaca data/produk.json */
const PAKAI_DB = TOKO.database === "auto"
  ? !/\.(vercel|netlify)\.app$/.test(location.hostname) && !["localhost", "127.0.0.1", ""].includes(location.hostname)
  : TOKO.database === true;

const WA_OK = /^62[1-9]\d{7,12}$/.test(TOKO.wa);
const KATEGORI = ["Semua", "Stetoskop", "Alat ukur", "Lab & reagen", "Alat bantu", "P3K & luka", "Lainnya"];
const CDN_FOTO = "https://down-id.img.susercontent.com/file/";

const POLA_IG = /^https:\/\/(www\.)?instagram\.com\//;
const POLA_FB = /^https:\/\/((www|m|web)\.)?(facebook\.com|fb\.watch)\//;
const POLA_YT = /^https:\/\/((www|m)\.)?(youtube\.com|youtu\.be)\//;
const linkIg = (p) => (POLA_IG.test(p.ig || "") ? p.ig : "");
const linkFb = (p) => (POLA_FB.test(p.fb || "") ? p.fb : "");
const linkYt = (p) => (POLA_YT.test(p.yt || "") ? p.yt : "");
const igProfil = POLA_IG.test(TOKO.instagram) ? TOKO.instagram : "";
const fbProfil = POLA_FB.test(TOKO.facebook) ? TOKO.facebook : "";
const ytProfil = POLA_YT.test(TOKO.youtube) ? TOKO.youtube : "";
const waTampil = WA_OK ? ("0" + TOKO.wa.slice(2)).replace(/^(\d{4})(\d{4})(\d+)$/, "$1-$2-$3") : "";

const $ = (id) => document.getElementById(id);
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const rupiah = (n) => "Rp" + String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
const waLink = (teks) => "https://wa.me/" + TOKO.wa + (teks ? "?text=" + encodeURIComponent(teks) : "");
const kurirDipakai = TOKO.kurir.map((k) => k.split(" ")[0]).join(" · ");

/* ---------- foto: Shopee ("s:<kode>") atau berkas lokal ("catalog/...") ---------- */
function fotoUrl(f, kecil) {
  if (!f) return "";
  if (f.startsWith("s:")) return CDN_FOTO + f.slice(2) + (kecil ? "_tn" : "");
  /* foto varian dari halaman Tokopedia toko (data/foto_varian.csv) */
  if (/^t:[\w/.~-]+$/.test(f)) return "https://images.tokopedia.net/img/cache/" + (kecil ? "200-square/" : "700/") + f.slice(2);
  return "/" + f.replace(/^\//, "");
}
function salahFoto(img) {
  const penuh = img.dataset.penuh;
  if (penuh && img.getAttribute("src") !== penuh) { img.src = penuh; return; }
  img.removeAttribute("onerror");
  if (img.dataset.seni && typeof senirupa === "function") {
    /* foto tidak bisa dimuat: pakai ilustrasi rancangan sebagai pengganti */
    img.insertAdjacentHTML("afterend", senirupa(img.dataset.seni) + '<span class="menyusul">Foto menyusul</span>');
    img.remove();
    return;
  }
  img.style.visibility = "hidden";
  if (img.dataset.induk && img.parentElement) img.parentElement.style.display = "none";
}
window.salahFoto = salahFoto;
const imgTag = (f, alt, opsi = {}) => {
  const kecil = fotoUrl(f, opsi.kecil !== false);
  const penuh = fotoUrl(f, false);
  const luar = f.startsWith("s:") || f.startsWith("t:");
  return `<img src="${esc(kecil)}" data-penuh="${esc(penuh)}" onerror="salahFoto(this)" alt="${esc(alt)}"` +
    `${luar ? ' referrerpolicy="no-referrer"' : ""} decoding="async"${opsi.cepat ? "" : ' loading="lazy"'}` +
    ` width="${opsi.w || 540}" height="${opsi.h || 540}"${opsi.induk ? ' data-induk="1"' : ""}${opsi.seni ? ` data-seni="${esc(opsi.seni)}"` : ""}>`;
};

/* ---------- state ---------- */
let products = [];
let unggulan = [];
let query = "";
let category = "Semua";
let urut = "";
let hargaMin = 0, hargaMaks = 0, hanyaTersedia = false;
let batasDatar = 24;
const grupTerbuka = new Set();
let slide = 0;
let terkirim = null;
/* ongkir otomatis (Biteship lewat api/ongkir.php); tidak disimpan di browser karena kutipan harga berlaku 2 jam */
let ongkirAktif = false, ongkirSudahDicek = false, ongkirManual = false, opsiOngkir = [], pilihOngkir = null, ongkirKunci = "", ongkirInstan = false, petaPembeli = null, pinPembeli = null;
let voucherAktif = null;       // { kode } setelah dicek
let lines = baca("anekamedica-pesanan", []);
let draft = Object.assign(
  { name: "", address: "", kecamatan: "", city: "", pos: "", phone: "", courier: TOKO.kurir[0], note: "", invoice: false, invoiceName: "", voucher: "", titik: "" },
  baca("anekamedica-alamat", {})
);
let favorit = new Set(baca("anekamedica-favorit", []).map(String));

function baca(kunci, awal) {
  try { return JSON.parse(localStorage.getItem(kunci)) || awal; } catch (e) { return awal; }
}
function simpan() {
  try {
    localStorage.setItem("anekamedica-pesanan", JSON.stringify(lines));
    localStorage.setItem("anekamedica-alamat", JSON.stringify(draft));
    localStorage.setItem("anekamedica-favorit", JSON.stringify([...favorit]));
  } catch (e) { /* penyimpanan browser mati: pesanan tetap jalan, hanya tidak diingat */ }
}

/* ---------- membaca data ---------- */
const HASIL_TES = /\b(hiv|syphilis|sifilis|hcg|hbsag|hbsab|hcv|hav|typoid|tifoid|dengue|ns1|narkoba|amp|mop|thc|met|coc|bzo|monotes|rapid test|multi drug|multi \d)\b/i;
/* harga grosir: [{min, harga}, ...] urut dari jumlah terkecil; hanya untuk barang tanpa varian */
function rapikanGrosir(g, harga) {
  return (Array.isArray(g) ? g : []).map((t) => ({ min: Number(t.min) || 0, harga: Number(t.harga) || 0 }))
    .filter((t) => t.min > 1 && t.harga > 0 && t.harga < harga).sort((a, b) => a.min - b.min);
}
function olahProduk(d) {
  return d.produk.filter((p) => !p.arsip).map((p) => {
    const varian = (p.varian || []).filter((v) => !v.arsip).map((v) => ({ nama: v.nama, harga: v.harga || p.harga, coret: v.coret || 0, stok: v.stok || 0, foto: v.foto || "", habis: !!v.habis }));
    return {
      id: String(p.kode), no: p.kode, name: p.nama, category: KATEGORI.includes(p.kategori) ? p.kategori : "Lainnya",
      price: p.harga, priceMax: p.hargaMaks || 0, coret: p.coret || 0, diskon: p.diskon || "", habis: !!p.habis,
      fotos: p.foto || [], varian, tier: p.tier || [], deskripsi: p.deskripsi || "", spek: p.spek || {},
      terjual: p.terjual || 0, terjualPlus: !!p.terjualPlus, rating: p.rating || 0, ulasan: p.jumlahUlasan || 0,
      ulasanPilihan: p.ulasan || [], sumber: p.sumber, diambil: p.diambil || "",
      ig: p.ig || "", fb: p.fb || "", yt: p.yt || "",
      grosir: varian.length ? [] : rapikanGrosir(p.grosir, p.harga),
      izin: String(p.izin || (TOKO.izinEdar || {})[p.kode] || "").trim(), tes: HASIL_TES.test(p.nama)
    };
  }).filter((p) => !(TOKO.sembunyikanTanpaIzin && !p.izin));
}
async function ambilJson(url) {
  const r = await fetch(url, { cache: "no-cache" });
  if (!r.ok) throw new Error(url + " HTTP " + r.status);
  return r.json();
}
async function muatProduk() {
  let d = null;
  if (PAKAI_DB) {
    try { d = await ambilJson("/api/produk.php"); }
    catch (e) { console.warn("database tidak terbaca, memakai data/produk.json:", e); }
  }
  if (!d) d = await ambilJson("/data/produk.json");
  products = olahProduk(d);
  const urutan = [...products].filter((p) => p.fotos.length && !p.habis)
    .sort((a, b) => b.terjual - a.terjual || b.rating - a.rating);
  unggulan = urutan.slice(0, 5);
}
const cariProduk = (id) => products.find((p) => p.id === String(id));

/* ---------- format ---------- */
function fmtTerjual(n, plus) {
  if (!n) return "";
  if (n >= 1000) {
    const rb = n / 1000;
    return (Number.isInteger(rb) ? String(rb) : rb.toLocaleString("id-ID", { maximumFractionDigits: 1 })) + "rb" + (plus ? "+" : "");
  }
  return String(n) + (plus ? "+" : "");
}
const fmtRating = (r) => r.toLocaleString("id-ID", { minimumFractionDigits: 1, maximumFractionDigits: 1 });
function fmtTanggal(t) {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(t || "");
  if (!m) return "";
  const bln = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
  return Number(m[3]) + " " + bln[Number(m[2]) - 1] + " " + m[1];
}
function sosial(p) {
  const bagian = [];
  if (p.rating && TOKO.tampilRatingBarang) bagian.push(`<span class="bintang">★ ${fmtRating(p.rating)}</span>${p.ulasan ? ` (${p.ulasan} ulasan)` : ""}`);
  const t = fmtTerjual(p.terjual, p.terjualPlus);
  if (t) bagian.push("Terjual " + t);
  /* angka terjual, rating, dan ulasan berasal dari toko Shopee Aneka Medica, diambil pada tanggal di detail barang */
  return bagian.length ? `<p class="sosial">${bagian.join(" · ")} <span class="sumber">di Shopee</span></p>` : "";
}
function hargaTampil(p) {
  const hs = p.varian.filter((a) => !a.habis).map((a) => a.harga);
  const min = Math.min(p.price, ...hs), max = Math.max(p.priceMax || p.price, ...hs);
  return min !== max ? rupiah(min) + " – " + rupiah(max) : rupiah(min);
}
function blokHarga(p) {
  const coret = p.coret ? `<span class="coret">${rupiah(p.coret)}</span>` : "";
  const dsk = p.diskon ? `<span class="diskon">-${esc(p.diskon.replace(/^-/, ""))}</span>` : "";
  return `<p class="harga">${hargaTampil(p)}</p>${coret || dsk ? `<p class="harga-lama">${coret} ${dsk}</p>` : ""}`;
}

/* ---------- ikon ---------- */
const S = (isi) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${isi}</svg>`;
const IKON_KAT = {
  "Semua": S('<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'),
  "Stetoskop": S('<path d="M6 3v6a4 4 0 0 0 8 0V3"/><path d="M10 13v3a4 4 0 0 0 8 0v-2"/><circle cx="18" cy="12" r="2"/>'),
  "Alat ukur": S('<path d="M4 16a8 8 0 1 1 16 0"/><path d="M12 16l4-5"/><path d="M3 20h18"/>'),
  "Lab & reagen": S('<path d="M9 3h6"/><path d="M10 3v6l-5 9a2 2 0 0 0 1.8 3h10.4a2 2 0 0 0 1.8-3l-5-9V3"/><path d="M7.5 15h9"/>'),
  "Alat bantu": S('<path d="M8 3h8"/><path d="M9 3l1 9h4l1-9"/><path d="M12 12v8"/><path d="M10 21h4"/>'),
  "P3K & luka": S('<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M12 10v7M8.5 13.5h7"/><path d="M9 7V5h6v2"/>'),
  "Lainnya": S('<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>')
};
const IKON = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 8v8M8 12h8"/></svg>`;
const HATI = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-9.3-9.4C1.5 7.9 3.6 4.5 7 4.5c2 0 3.6 1.1 5 2.9 1.4-1.8 3-2.9 5-2.9 3.4 0 5.5 3.4 4.3 6.6-1.8 4.8-9.3 9.4-9.3 9.4z"/></svg>`;

/* ---------- ilustrasi rancangan sendiri (dipakai bila foto belum ada atau gagal dimuat) ---------- */
const SENI = {
  "Stetoskop": '<path d="M82 52v42a38 38 0 0 0 76 0V52" fill="none" stroke="#163e7a" stroke-width="8" stroke-linecap="round"/><path d="M120 132v22" stroke="#163e7a" stroke-width="8" stroke-linecap="round"/><circle cx="82" cy="46" r="9" fill="#d0121a"/><circle cx="158" cy="46" r="9" fill="#d0121a"/><circle cx="120" cy="176" r="26" fill="#163e7a"/><circle cx="120" cy="176" r="15" fill="#fff"/><circle cx="120" cy="176" r="6" fill="#d0121a"/>',
  "Alat ukur": '<circle cx="120" cy="100" r="58" fill="#fff" stroke="#163e7a" stroke-width="8"/><path d="M80 128a50 50 0 0 1 80 0" fill="none" stroke="#e4e6ea" stroke-width="10" stroke-linecap="round"/><path d="M80 128a50 50 0 0 1 22-38" fill="none" stroke="#2e9d57" stroke-width="10" stroke-linecap="round"/><path d="M102 90a50 50 0 0 1 36 0" fill="none" stroke="#f0b429" stroke-width="10" stroke-linecap="round"/><path d="M138 90a50 50 0 0 1 22 38" fill="none" stroke="#d0121a" stroke-width="10" stroke-linecap="round"/><path d="M120 108l20-30" stroke="#163e7a" stroke-width="6" stroke-linecap="round"/><circle cx="120" cy="108" r="8" fill="#163e7a"/><path d="M120 158c0 22-30 18-30 40" fill="none" stroke="#163e7a" stroke-width="6" stroke-linecap="round"/><ellipse cx="90" cy="206" rx="14" ry="18" fill="#d0121a"/>',
  "Lab & reagen": '<path d="M104 40h32v46l40 76a12 12 0 0 1-11 18H75a12 12 0 0 1-11-18l40-76z" fill="#fff" stroke="#163e7a" stroke-width="8" stroke-linejoin="round"/><path d="M88 138h64l24 46a6 6 0 0 1-6 9H70a6 6 0 0 1-6-9z" fill="#d0121a" opacity=".85"/><circle cx="112" cy="158" r="5" fill="#fff"/><circle cx="132" cy="172" r="4" fill="#fff"/><circle cx="120" cy="14" r="0"/><rect x="96" y="34" width="48" height="10" rx="5" fill="#163e7a"/><path d="M196 96v70a10 10 0 0 0 20 0V96z" fill="#fff" stroke="#163e7a" stroke-width="6"/><path d="M196 130h20v36a10 10 0 0 1-20 0z" fill="#2e9d57"/>',
  "Alat bantu": '<path d="M96 70a30 30 0 1 1 60 0" fill="none" stroke="#163e7a" stroke-width="10" stroke-linecap="round"/><path d="M96 70v118" stroke="#163e7a" stroke-width="10" stroke-linecap="round"/><rect x="86" y="188" width="20" height="14" rx="6" fill="#d0121a"/><path d="M170 96v92" stroke="#d0121a" stroke-width="10" stroke-linecap="round"/><path d="M158 96h24" stroke="#d0121a" stroke-width="10" stroke-linecap="round"/><rect x="160" y="188" width="20" height="14" rx="6" fill="#163e7a"/>',
  "P3K & luka": '<rect x="50" y="86" width="140" height="104" rx="14" fill="#d0121a"/><path d="M96 86V70a10 10 0 0 1 10-10h28a10 10 0 0 1 10 10v16" fill="none" stroke="#163e7a" stroke-width="8"/><rect x="108" y="108" width="24" height="60" rx="4" fill="#fff"/><rect x="90" y="126" width="60" height="24" rx="4" fill="#fff"/><g transform="rotate(-24 190 70)"><rect x="150" y="56" width="84" height="28" rx="8" fill="#f4d6b0" stroke="#d9b48a" stroke-width="3"/><rect x="178" y="56" width="28" height="28" fill="#fff" opacity=".7"/></g>',
  "Lainnya": '<path d="M120 52l66 34v68l-66 34-66-34V86z" fill="#fff" stroke="#163e7a" stroke-width="8" stroke-linejoin="round"/><path d="M54 86l66 34 66-34M120 120v68" fill="none" stroke="#163e7a" stroke-width="8" stroke-linejoin="round"/><rect x="104" y="30" width="32" height="12" rx="6" fill="#d0121a"/>',
  "Favorit": '<path d="M120 196s-72-44-72-98c0-30 22-46 44-46 14 0 24 8 28 18 4-10 14-18 28-18 22 0 44 16 44 46 0 54-72 98-72 98z" fill="#d0121a" stroke="#fff" stroke-width="8" stroke-linejoin="round"/><path d="M84 88c4-10 14-14 22-12" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" opacity=".7"/><circle cx="190" cy="56" r="5" fill="#f0b429"/><circle cx="52" cy="60" r="4" fill="#f0b429"/><circle cx="196" cy="150" r="3" fill="#163e7a"/>'
};
function senirupa(kat, polos) {
  const id = "sg" + String(kat).replace(/[^a-z]/gi, "").toLowerCase();
  return `<svg class="seni" viewBox="0 0 240 240" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
    <defs><linearGradient id="${id}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#eef4fc"/><stop offset="1" stop-color="#c9dcf3"/></linearGradient></defs>
    <rect width="240" height="240" fill="url(#${id})"/>
    <circle cx="206" cy="34" r="46" fill="#fff" opacity=".55"/><circle cx="26" cy="214" r="56" fill="#fff" opacity=".4"/>
    <g>${SENI[kat] || SENI["Lainnya"]}</g></svg>`;
}
const jumlahKat = (n) => products.filter((p) => n === "Semua" || p.category === n).length;

/* ---------- bagian statis yang bergantung pada TOKO ---------- */
function renderToko() {
  document.title = TOKO.nama + (TOKO.kota ? " · " + TOKO.kota : "") + " · Alat kesehatan";
  $("nama-toko").textContent = TOKO.nama;
  const sub = [TOKO.kota, TOKO.rating ? "Rating " + TOKO.rating : ""].filter(Boolean).join(" · ");
  $("sub-toko").textContent = sub;
  $("sub-toko").hidden = !sub;

  const pita = [
    [TOKO.nama, TOKO.kota].filter(Boolean).join(" · "),
    "Ongkir dihitung otomatis saat pesan",
    "Kurir: " + kurirDipakai,
    WA_OK ? "Pembayaran dikonfirmasi penjual di WhatsApp" : "Pemesanan online segera dibuka"
  ].map((t) => "<span>" + esc(t) + "</span>");
  $("pita").innerHTML = pita.join("") + pita.map((s) => s.replace("<span>", '<span aria-hidden="true">')).join("");

  $("info").innerHTML = `
    <div class="kotak biru">
      <div class="kecil">${TOKO.kota ? "Dikirim dari " + esc(TOKO.kota) : "Pengiriman"}</div>
      <h2 id="info-ongkir-judul">Ongkir dihitung otomatis.</h2>
      <p id="info-ongkir-isi">${esc(teksInfoOngkir())}</p>
    </div>
    <div class="kotak merah-kotak">
      ${WA_OK ? `
      <div class="kecil">Pesan lewat WhatsApp</div>
      <h2>Kirim pesanan, bayar sesuai total.</h2>
      <p>Barang dikirim setelah dana tercatat masuk di rekening penjual.</p>` : `
      <div class="kecil">Pemesanan</div>
      <h2>Chat WhatsApp toko segera dibuka.</h2>
      <p>Lihat dulu barang dan harganya di etalase ini.${igProfil ? ` Video barang ada di <a href="${esc(igProfil)}" target="_blank" rel="noopener">Instagram kami</a>.` : ""}</p>`}
    </div>`;

  $("langkah").innerHTML = `
    <article><div class="nomor">1</div><h2>Pilih barang</h2><p>Dari banner, kotak pencarian, atau kategori.</p></article>
    <article><div class="nomor">2</div><h2>Isi alamat</h2><p id="langkah-alamat">Nama penerima, alamat, kecamatan, kota, dan kode pos. Tekan Cek ongkir, lalu pilih kurir.</p></article>
    <article><div class="nomor">3</div><h2>Kirim ke WhatsApp</h2><p id="langkah-bayar">Total sudah termasuk ongkir. Transfer ke rekening resmi, lalu kirim bukti transfer.</p></article>`;

  $("jaminan").innerHTML = [
    [S('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>'), "Bantuan pelanggan",
      WA_OK ? "Chat WhatsApp" + (TOKO.jamBalas ? ", " + TOKO.jamBalas : "") : "Chat WhatsApp segera dibuka"],
    [S('<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M7 15h4"/>'), "Pembayaran dikonfirmasi penjual", "Barang dikirim setelah dana tercatat masuk"],
    [S('<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>'), "Pengiriman", "Kurir: " + kurirDipakai]
  ].map(([ikon, judul, isi]) => `<div class="butir">${ikon}<p><strong>${esc(judul)}</strong><span>${esc(isi)}</span></p></div>`).join("");

  const lacak = Object.keys(TOKO.linkLacak || {}).filter((k) => /^https:\/\//.test(TOKO.linkLacak[k]));
  $("kaki").innerHTML = `
    <div>
      <img class="logo" src="/logo.jpg" alt="" width="44" height="44" loading="lazy">
      <p class="nama">${esc(TOKO.nama)}</p>
      ${TOKO.kota ? `<p class="kecil">${esc(TOKO.nama)} · ${esc(TOKO.kota)}</p>` : ""}
      ${TOKO.alamat ? `<p class="kecil">${esc(TOKO.alamat)}</p>` : ""}
      ${TOKO.jamBalas ? `<p class="kecil">Jam balas: ${esc(TOKO.jamBalas)}</p>` : ""}
      ${TOKO.izinToko ? `<p class="kecil">Izin: ${esc(TOKO.izinToko)}</p>` : ""}
      ${WA_OK ? `<p class="kecil">Nomor WhatsApp resmi: <strong>${esc(waTampil)}</strong></p>` : ""}
      ${igProfil ? `<p><a href="${esc(igProfil)}" target="_blank" rel="noopener">Instagram ${esc(TOKO.nama)}</a></p>` : ""}
      ${fbProfil ? `<p><a href="${esc(fbProfil)}" target="_blank" rel="noopener">Facebook ${esc(TOKO.nama)}</a></p>` : ""}
      ${ytProfil ? `<p><a href="${esc(ytProfil)}" target="_blank" rel="noopener">YouTube ${esc(TOKO.nama)}</a></p>` : ""}
    </div>
    <div>
      <strong>Kategori</strong>
      ${KATEGORI.filter((n) => n !== "Semua").map((n) => `<button type="button" class="tautan" data-kategori="${esc(n)}">${esc(n)}</button>`).join("")}
    </div>
    <div>
      <strong>Kurir dan lacak paket</strong>
      <p class="kecil">${TOKO.kurir.map((k) => {
        const u = (TOKO.linkLacak || {})[k];
        return /^https:\/\//.test(u || "") ? `<a href="${esc(u)}" target="_blank" rel="noopener">${esc(k)} (lacak)</a>` : esc(k);
      }).join("<br>")}</p>
      ${TOKO.linkCekOngkir && /^https:\/\//.test(TOKO.linkCekOngkir) ? `<p class="kecil"><a href="${esc(TOKO.linkCekOngkir)}" target="_blank" rel="noopener">Cek ongkir</a></p>` : ""}
    </div>
    <div>
      <strong>Bantuan</strong>
      <p class="kecil"><a href="/kebijakan.html#bayar">Cara bayar aman</a><br><a href="/kebijakan.html#retur">Retur dan garansi</a><br><a href="/kebijakan.html#privasi">Kebijakan privasi</a></p>
      <img class="wm" src="/henqiesoo.png" alt="Henqiesoo" loading="lazy" onerror="this.remove()">
    </div>`;

  $("kurir").innerHTML = TOKO.kurir.map((k) => `<option>${esc(k)}</option>`).join("");
  $("blok-invoice").hidden = !TOKO.layaniInvoice;
  const wa = $("wa");
  if (WA_OK) wa.href = waLink("Halo " + TOKO.nama + ", saya mau tanya barang.");
  else {
    wa.removeAttribute("href"); wa.removeAttribute("target");
    wa.setAttribute("role", "button"); wa.tabIndex = 0;
    let jeda;
    const info = () => { $("wa-info").hidden = false; clearTimeout(jeda); jeda = setTimeout(() => { $("wa-info").hidden = true; }, 4000); };
    wa.addEventListener("click", info);
    wa.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); info(); } });
  }
  $("catatan-laci").innerHTML = WA_OK ? "" : `
    <p class="catatan-laci">Pemesanan lewat WhatsApp belum dibuka. Pesanan Anda tetap tersimpan di perangkat ini.${igProfil ? `<br>
    <a class="tombol-ghost" style="margin-top:8px" href="${esc(igProfil)}" target="_blank" rel="noopener">Buka Instagram</a>` : ""}</p>`;
  $("catatan-voucher").textContent = TOKO.voucher.aktif
    ? (TOKO.voucher.catatan || "Potongan dari voucher dikonfirmasi penjual di WhatsApp.")
    : "Voucher belum aktif.";
  $("kolom-voucher").hidden = !TOKO.voucher.aktif;
  $("chat-buka").hidden = !TOKO.chat.endpoint;
}

/* ---------- banner: hanya bagian ini yang digambar ulang oleh timer ---------- */
function renderBanner() {
  const p = unggulan[slide];
  if (!p) { $("banner").hidden = true; return; }
  $("banner").hidden = false;
  $("banner").innerHTML = `
    <div>
      <div class="kecil" style="color:var(--brand);font-weight:700">Pilihan etalase</div>
      <h1>${esc(p.name)}</h1>
      ${sosial(p)}
      <p class="kecil">Harga sudah tertera. Pilih varian, isi alamat, lalu kirim lewat WhatsApp.</p>
      <p class="harga">${hargaTampil(p)}</p>
      <button class="merah" type="button" data-detail="${p.id}">Lihat dan pesan</button>
      ${linkIg(p) ? `<a class="tombol-ghost" style="margin-left:8px" href="${esc(linkIg(p))}" target="_blank" rel="noopener">Lihat video</a>` : ""}
    </div>
    ${imgTag(p.fotos[0], p.name, { cepat: true, kecil: false, w: 320, h: 320 }).replace("<img ", '<img class="foto-banner" ')}`;
  document.querySelectorAll("#titik button").forEach((b, i) => b.classList.toggle("nyala", i === slide));
}
function renderTitik() {
  $("titik").innerHTML = unggulan.map((_, i) =>
    `<button type="button" data-slide="${i}" aria-label="Banner ${i + 1}"></button>`).join("");
}

let timer = null;
let jeda = false;
const kurangGerak = window.matchMedia("(prefers-reduced-motion: reduce)");
function hentiTimer() { clearInterval(timer); timer = null; }
function mulaiTimer() {
  hentiTimer();
  if (kurangGerak.matches || document.hidden || jeda || unggulan.length < 2) return;
  timer = setInterval(() => { slide = (slide + 1) % unggulan.length; renderBanner(); }, 6000);
}
function tahan(nilai) { jeda = nilai; nilai ? hentiTimer() : mulaiTimer(); }
["banner", "titik"].forEach((id) => {
  const el = $(id);
  el.addEventListener("mouseenter", () => tahan(true));
  el.addEventListener("mouseleave", () => { if (!el.contains(document.activeElement)) tahan(false); });
  el.addEventListener("focusin", () => tahan(true));
  el.addEventListener("focusout", () => { if (!el.matches(":hover")) tahan(false); });
});
document.addEventListener("visibilitychange", mulaiTimer);
kurangGerak.addEventListener("change", mulaiTimer);

/* ---------- menu dan etalase ---------- */
function renderMenu() {
  $("menu").innerHTML = KATEGORI.map((n) =>
    `<button type="button" data-kategori="${esc(n)}" class="${n === category ? "aktif" : ""}">${esc(n)}</button>`).join("") +
    (favorit.size ? `<button type="button" data-kategori="Favorit" class="${category === "Favorit" ? "aktif" : ""}">♥ Favorit (${favorit.size})</button>` : "") +
    (igProfil ? `<a href="${esc(igProfil)}" target="_blank" rel="noopener">Instagram</a>` : "") +
    (fbProfil ? `<a href="${esc(fbProfil)}" target="_blank" rel="noopener">Facebook</a>` : "");
  $("kategori").innerHTML = KATEGORI.map((n) =>
    `<button type="button" class="${n === category ? "aktif" : ""}" data-kategori="${esc(n)}">${IKON_KAT[n] || ""}${esc(n)}<small>${products.length ? jumlahKat(n) + " barang" : "&nbsp;"}</small></button>`).join("");
}

function tombolLove(p, kelas = "") {
  const on = favorit.has(p.id);
  return `<button type="button" class="tombol-love ${kelas} ${on ? "aktif" : ""}" data-love="${p.id}" aria-pressed="${on}" aria-label="Simpan ${esc(p.name)} ke favorit">${HATI}</button>`;
}


/* ---------- panel kategori: kolase foto barang terlaris di atas ilustrasi rancangan ---------- */
function panelHtml(kat, judul, isi, jumlahTeks, kelas, tombol) {
  const foto = isi.filter((p) => p.fotos.length).slice(0, 3);
  return `<div class="sorot-panel ${kelas}">
      ${senirupa(kat)}
      ${foto.length ? `<div class="kolase" aria-hidden="true">${foto.map((p) => `<div class="kfoto">${imgTag(p.fotos[0], "", { induk: true, w: 200, h: 200 })}</div>`).join("")}</div>` : ""}
      <div class="sorot-isi">
        <h2>${esc(judul)}</h2>
        <p>${esc(jumlahTeks)}</p>
        ${tombol}
      </div>
    </div>`;
}
function renderFavorit() {
  const el = $("sorotan");
  const ada = products.filter((p) => favorit.has(p.id));
  if (!ada.length) { el.innerHTML = ""; return; }
  el.innerHTML = `<section class="sorot" aria-label="Favorit Anda">
    ${panelHtml("Favorit", "Favorit Anda", ada, ada.length + " barang yang Anda simpan", "favorit", `<button type="button" data-kategori="Favorit">Lihat semua favorit</button>`)}
    <div class="grid">${ada.slice(0, 4).map(kartu).join("")}</div>
  </section>`;
}

function kartu(p) {
  const foto = p.fotos.length
    ? `<button type="button" class="buka-detail" data-detail="${p.id}" aria-label="Lihat detail ${esc(p.name)}">${imgTag(p.fotos[0], p.name, { seni: p.category })}</button>`
    : `<button type="button" class="buka-detail tanpa-foto-seni" data-detail="${p.id}" aria-label="Lihat detail ${esc(p.name)}">${senirupa(p.category)}<span class="menyusul">Foto menyusul</span></button>`;
  const tombol = p.habis
    ? `<button class="tambah" type="button" disabled>Stok habis</button>`
    : `<button class="tambah" type="button" ${p.varian.length ? `data-detail="${p.id}"` : `data-tambah="${p.id}"`}>${p.varian.length ? "Pilih varian" : "Tambah"}</button>`;
  return `
    <article class="kartu ${p.habis ? "habis" : ""}">
      <div class="gambar">${foto}${p.diskon ? `<span class="lencana-diskon">-${esc(p.diskon.replace(/^-/, ""))}</span>` : ""}${tombolLove(p, "di-foto")}</div>
      <div class="isi">
        <h3><button type="button" class="nama-produk" data-detail="${p.id}">${esc(p.name)}</button></h3>
        ${blokHarga(p)}
        ${sosial(p)}
        <p class="kode">Kode ${p.no}${p.varian.length ? ` · ${p.varian.length} varian` : ""}${p.grosir.length ? ` · <strong class="tanda-grosir">Grosir</strong>` : ""}</p>
        ${linkIg(p) || linkFb(p) ? `<div class="video-kartu">${linkIg(p) ? `<a href="${esc(linkIg(p))}" target="_blank" rel="noopener">Video IG</a>` : ""}${linkFb(p) ? `<a href="${esc(linkFb(p))}" target="_blank" rel="noopener">Video FB</a>` : ""}</div>` : ""}
        ${tombol}
      </div>
    </article>`;
}

function cocok(p, tokens) {
  if (category !== "Semua" && (category === "Favorit" ? !favorit.has(p.id) : p.category !== category)) return false;
  if (hargaMin && p.price < hargaMin && !(p.priceMax && p.priceMax >= hargaMin)) return false;
  if (hargaMaks && p.price > hargaMaks) return false;
  if (hanyaTersedia && p.habis) return false;
  if (!tokens.length) return true;
  const kata = (p.name + " " + (p.spek.merek || "") + " " + p.category).toLowerCase();
  return tokens.every((t) => kata.includes(t));
}
function urutkan(list, mode) {
  const arr = [...list];
  const akhirHabis = (a, b) => Number(a.habis) - Number(b.habis);
  const cmp = {
    terlaris: (a, b) => b.terjual - a.terjual || b.rating - a.rating,
    rating: (a, b) => b.rating - a.rating || b.ulasan - a.ulasan, /* hanya bila tampilRatingBarang */
    termurah: (a, b) => a.price - b.price,
    termahal: (a, b) => b.price - a.price,
    kode: (a, b) => a.no - b.no
  }[mode] || ((a, b) => b.terjual - a.terjual || a.no - b.no);
  return arr.sort((a, b) => akhirHabis(a, b) || cmp(a, b));
}

function renderEtalase() {
  const kata = query.trim().toLowerCase();
  const kodeCocok = /^\d{1,4}$/.test(kata) && products.some((p) => String(p.no) === String(Number(kata)));
  const tokens = kodeCocok ? [] : kata.split(/\s+/).filter(Boolean);
  const sumber = kodeCocok ? products.filter((p) => String(p.no) === String(Number(kata))) : products;
  const tampil = sumber.filter((p) => cocok(p, tokens));
  $("hitungan").textContent = tampil.length + " dari " + products.length + " barang.";
  const aktifFilter = !!(kata || urut || hargaMin || hargaMaks || hanyaTersedia || category !== "Semua");
  $("sorotan").hidden = aktifFilter;

  let html = "";
  if (!tampil.length) {
    html = category === "Favorit" ? "<p>Belum ada barang favorit. Tekan ikon hati pada barang untuk menyimpannya.</p>" : "<p>Tidak ada barang yang cocok. Coba kata lain atau ubah filter.</p>";
  } else if (aktifFilter) {
    const urutan = urutkan(tampil, urut || "terlaris");
    const ada = urutan.slice(0, batasDatar);
    html = `<div class="grid">${ada.map(kartu).join("")}</div>` +
      (urutan.length > ada.length ? `<div class="lebih"><button type="button" class="tombol-ghost" data-lebih="datar">Tampilkan ${Math.min(24, urutan.length - ada.length)} lagi (sisa ${urutan.length - ada.length})</button></div>` : "");
  } else {
    html = KATEGORI.filter((n) => n !== "Semua").map((n, idx) => {
      const isi = urutkan(tampil.filter((p) => p.category === n), "terlaris");
      if (!isi.length) return "";
      const terbuka = grupTerbuka.has(n);
      const atas = isi.slice(0, 4);
      const bawah = terbuka ? isi.slice(4) : isi.slice(4, 8);
      /* panel bergantian kiri dan kanan (zig-zag) agar halaman tidak monoton */
      return `<section class="sorot ${idx % 2 ? "kanan" : ""}" aria-label="${esc(n)}">
          ${panelHtml(n, n, isi, isi.length + " barang di etalase", idx % 2 ? "kedua" : "", `<button type="button" data-kategori="${esc(n)}">Lihat semua</button>`)}
          <div class="grid">${atas.map(kartu).join("")}</div>
        </section>
        ${bawah.length ? `<div class="grid grid-lanjut">${bawah.map(kartu).join("")}</div>` : ""}
        ${isi.length > 8 ? `<div class="lebih"><button type="button" class="tombol-ghost" data-grup="${esc(n)}">${terbuka ? "Tampilkan lebih sedikit" : "Lihat semua " + isi.length + " barang " + esc(n.toLowerCase())}</button></div>` : ""}`;
    }).join("");
  }
  $("daftar").innerHTML = html;
  if (aktifFilter) $("sorotan").innerHTML = ""; else renderFavorit();
  renderMenu();
}

/* ---------- iklan, sorotan kategori, kabar toko ---------- */
const IKLAN = [];
const BERITA = [];
function renderTambahan() {
  $("iklan").hidden = !IKLAN.length;
  /* panel kategori sekarang dibuat di renderEtalase() agar semua kategori dan favorit tampil */
  $("berita").hidden = !BERITA.length;
}

/* ---------- voucher ---------- */
async function sha256(teks) {
  if (!window.crypto || !crypto.subtle) throw new Error("tanpa crypto");
  const buf = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(teks));
  return [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, "0")).join("");
}
function aturanVoucherBerlaku() {
  const v = TOKO.voucher;
  if (!v.aktif || !(v.nilai > 0)) return false;
  if (v.berlakuSampai && new Date().toISOString().slice(0, 10) > v.berlakuSampai) return false;
  return true;
}
function hitungPotongan(subtotal) {
  if (!voucherAktif || !aturanVoucherBerlaku()) return 0;
  const v = TOKO.voucher;
  if (v.minBelanja && subtotal < v.minBelanja) return 0;
  let p = v.jenis === "nominal" ? v.nilai : Math.floor(subtotal * v.nilai / 100);
  if (v.maksPotongan > 0) p = Math.min(p, v.maksPotongan);
  return Math.max(0, Math.min(p, subtotal));
}
async function pakaiVoucher() {
  const kode = $("voucher").value.trim().toUpperCase();
  const info = $("status-voucher");
  voucherAktif = null;
  if (!kode) { info.textContent = ""; renderKeranjang(); return; }
  if (!aturanVoucherBerlaku()) { info.textContent = "Voucher belum aktif atau sudah berakhir."; renderKeranjang(); return; }
  const v = TOKO.voucher;
  let valid = (v.kodePublik || []).some((k) => String(k).trim().toUpperCase() === kode);
  if (!valid && (v.kodeHash || []).length) {
    try { valid = v.kodeHash.map((h) => String(h).toLowerCase()).includes(await sha256(kode)); }
    catch (e) { info.textContent = "Browser ini tidak bisa mengecek kode. Kode tetap dikirim ke penjual untuk dicek."; draft.voucher = kode; simpan(); return; }
  }
  if (!valid) { info.textContent = "Kode tidak dikenali. Periksa penulisan, atau tanyakan ke penjual."; renderKeranjang(); return; }
  const subtotal = rinciKeranjang().reduce((t, i) => t + i.harga * i.qty, 0);
  if (v.minBelanja && subtotal < v.minBelanja) {
    info.textContent = "Kode dikenali. Minimal belanja " + rupiah(v.minBelanja) + " untuk memakai voucher ini.";
  } else info.textContent = "Kode dikenali. Potongan dikonfirmasi penjual di WhatsApp.";
  voucherAktif = { kode };
  draft.voucher = kode;
  simpan();
  renderKeranjang();
}

/* ---------- keranjang ---------- */
const kunciBaris = (l) => l.id + "|" + (l.v || "");
/* batas jumlah per barang; sama dengan maksJumlah() di api/keranjang.php */
const maksJumlah = (p) => (p && p.grosir.length ? 10000 : 999);
const batasiJumlah = (p, n) => Math.max(1, Math.min(maksJumlah(p), Math.floor(Number(n)) || 1));
function hargaSatuan(p, v, qty) {
  const a = p.varian.find((x) => x.nama === v);
  if (a) return a.harga;
  const t = p.grosir.filter((g) => qty >= g.min).pop();
  return t ? t.harga : p.price;
}
function rinciKeranjang() {
  return lines.map((l) => {
    const barang = cariProduk(l.id);
    if (!barang) return null;
    const v = barang.varian.some((a) => a.nama === l.v) ? l.v : "";
    if (barang.varian.length && !v) return null;
    return { barang, qty: l.qty, v, harga: hargaSatuan(barang, v, l.qty), kunci: kunciBaris(l) };
  }).filter(Boolean);
}
function kekurangan() {
  const k = [];
  if (!WA_OK) k.push("Pemesanan lewat WhatsApp belum dibuka");
  if (!rinciKeranjang().length) k.push("pilih minimal 1 barang");
  if (!draft.name.trim()) k.push("isi nama penerima");
  if (!/^(\+?62|0)8\d{7,12}$/.test(draft.phone.replace(/[\s-]/g, ""))) k.push("isi nomor HP penerima (08xx…)");
  if (!draft.address.trim()) k.push("isi alamat lengkap");
  if (!draft.kecamatan.trim()) k.push("isi kecamatan");
  if (!draft.city.trim()) k.push("isi kota/kabupaten");
  if (!/^\d{5}$/.test(draft.pos.trim())) k.push("isi kode pos 5 angka");
  if (TOKO.layaniInvoice && draft.invoice && !draft.invoiceName.trim()) k.push("isi nama untuk invoice");
  if (ongkirAktif && !ongkirManual && /^\d{5}$/.test(draft.pos.trim()) && !pilihOngkir) k.push("tekan Cek ongkir lalu pilih kurir");
  return k;
}
/* satu hitungan untuk laci, layar sukses, dan pesan WhatsApp; admin/pesanan.php memakai label yang sama.
   Hanya baris yang benar-benar berlaku: tidak ada biaya layanan, dan potongan muncul hanya bila voucher terpakai. */
function hitungBayar(subtotal, potongan, ongkir) {
  return { subtotal, potongan, kodeVoucher: potongan ? voucherAktif.kode : "", ongkir: ongkir ? { label: ongkir.label, harga: ongkir.harga } : null, total: subtotal - potongan + (ongkir ? ongkir.harga : 0) };
}
const labelTotal = (b) => (b.ongkir ? "Total pembayaran" : "Total sementara");
function htmlRincianBayar(b, jumlah) {
  return `<dl class="rincian">
    <div><dt>Subtotal pesanan <span class="kecil">(${jumlah.toLocaleString("id-ID")} barang)</span></dt><dd>${rupiah(b.subtotal)}</dd></div>
    <div><dt>Subtotal pengiriman${b.ongkir ? `<br><span class="kecil">${esc(b.ongkir.label)}</span>` : ""}</dt><dd${b.ongkir ? "" : ' class="belum"'}>${b.ongkir ? rupiah(b.ongkir.harga) : ongkirAktif && !ongkirManual ? "Belum dipilih" : "Dikonfirmasi penjual"}</dd></div>
    ${b.potongan ? `<div><dt>Voucher diskon<br><span class="kecil">${esc(b.kodeVoucher)}, dikonfirmasi penjual</span></dt><dd class="potong">−${rupiah(b.potongan)}</dd></div>` : ""}
    <div class="jumlah-akhir"><dt>${labelTotal(b)}</dt><dd>${rupiah(b.total)}</dd></div>
  </dl>`;
}
function renderKeranjang() {
  renderOngkir();
  const rinci = rinciKeranjang();
  const jumlah = rinci.reduce((t, i) => t + i.qty, 0);
  const subtotal = rinci.reduce((t, i) => t + i.harga * i.qty, 0);
  const potongan = hitungPotongan(subtotal);
  $("jumlah").textContent = jumlah;
  const bayar = hitungBayar(subtotal, potongan, pilihOngkir);
  $("rincian-bayar").hidden = !rinci.length;
  $("rincian-bayar").innerHTML = rinci.length ? "<h2>Rincian pembayaran</h2>" + htmlRincianBayar(bayar, jumlah) +
    (bayar.ongkir ? "" : `<p class="kecil">${ongkirAktif && !ongkirManual ? "Total belum termasuk ongkir. Isi kode pos, tekan Cek ongkir, lalu pilih kurir." : "Total belum termasuk ongkir. Penjual mengonfirmasi ongkir lewat WhatsApp."}</p>`) : "";
  $("total-kaki").hidden = !rinci.length;
  $("total-kaki").innerHTML = rinci.length ? `<span class="kecil">${labelTotal(bayar)}</span><strong>${rupiah(bayar.total)}</strong>${bayar.ongkir ? "" : '<span class="kecil">Belum termasuk ongkir</span>'}` : "";
  $("isi-keranjang").innerHTML = rinci.length ? rinci.map((i) => `
    <div class="item">
      <p><strong>${esc(i.barang.name)}</strong>${i.v ? `<br><span class="kecil">Varian: ${esc(i.v)}</span>` : ""}<br>${rupiah(i.harga * i.qty)}${i.harga < i.barang.price && i.barang.grosir.length ? `<br><span class="kecil">Harga grosir ${rupiah(i.harga)} per pcs</span>` : ""}</p>
      <div class="baris">
        <button type="button" data-qty="${esc(i.kunci)}" data-ubah="-1" aria-label="Kurangi">−</button>
        <input class="isi-jumlah" type="number" inputmode="numeric" min="1" max="${maksJumlah(i.barang)}" value="${i.qty}" data-isi-qty="${esc(i.kunci)}" aria-label="Jumlah ${esc(i.barang.name)}">
        <button type="button" data-qty="${esc(i.kunci)}" data-ubah="1" aria-label="Tambah">+</button>
        <button type="button" class="hapus" data-hapus="${esc(i.kunci)}" aria-label="Hapus ${esc(i.barang.name)}">Hapus</button>
      </div>
    </div>`).join("") : '<p class="kecil">Belum ada barang.</p>';
  $("status-kirim").innerHTML = terkirim ? htmlTerkirim() : "";
  const kurang = kekurangan();
  $("kirim").disabled = kurang.length > 0;
  $("petunjuk").textContent = !kurang.length ? "" :
    (WA_OK ? "Tombol kirim aktif setelah Anda: " + kurang.join(", ") + "." : kurang[0] + ".");
  $("kosongkan").hidden = !rinci.length;
}
function tambah(id, v = "", n = 1) {
  const ada = lines.find((l) => l.id === id && (l.v || "") === v);
  const p = cariProduk(id);
  if (ada) ada.qty = batasiJumlah(p, ada.qty + n); else lines.push({ id, v, qty: batasiJumlah(p, n) });
  terkirim = null;
  simpan();
  renderKeranjang();
}
function ubahQty(kunci, qty) {
  lines = qty < 1 ? lines.filter((l) => kunciBaris(l) !== kunci) : lines.map((l) => (kunciBaris(l) === kunci ? { ...l, qty: batasiJumlah(cariProduk(l.id), qty) } : l));
  terkirim = null;
  simpan();
  renderKeranjang();
}

/* ---------- ongkir otomatis ---------- */
function teksInfoOngkir() {
  if (ongkirAktif || !ongkirSudahDicek) return "Isi kode pos, tekan Cek ongkir, lalu pilih " + TOKO.kurir.join(", ").replace(/, ([^,]*)$/, ", atau $1") + ". Untuk Gojek, tandai titik alamat di peta. Ongkir langsung masuk ke total bayar.";
  return "Pilih " + kurirDipakai + ". Penjual membalas dengan nominal ongkir lewat WhatsApp sebelum Anda transfer.";
}
function perbaruiInfoOngkir() {
  const j = $("info-ongkir-judul"), i = $("info-ongkir-isi");
  if (!j || !i) return;
  j.textContent = ongkirAktif ? "Ongkir dihitung otomatis." : "Ongkir dikonfirmasi penjual.";
  i.textContent = teksInfoOngkir();
  if (!ongkirAktif) {
    const a = $("langkah-alamat"), b = $("langkah-bayar");
    if (a) a.textContent = "Nama penerima, alamat, kecamatan, kota, kode pos, dan kurir.";
    if (b) b.textContent = "Penjual membalas dengan ongkir. Transfer ke rekening resmi, lalu kirim bukti transfer.";
  }
}
function kunciOngkir() { return draft.pos.trim() + "|" + (ongkirInstan ? draft.titik || "" : "") + "|" + rinciKeranjang().map((i) => i.kunci + "x" + i.qty).join(","); }
function renderOngkir() {
  if (!ongkirAktif) return;
  if (ongkirKunci && ongkirKunci !== kunciOngkir()) { opsiOngkir = []; pilihOngkir = null; ongkirKunci = ""; $("status-ongkir").textContent = "Keranjang, kode pos, atau titik lokasi berubah. Tekan Cek ongkir lagi."; }
  $("blok-ongkir").hidden = ongkirManual;
  $("blok-titik").hidden = !ongkirInstan;
  $("status-titik").textContent = draft.titik ? "Titik lokasi terpasang." : "";
  $("label-kurir").hidden = !ongkirManual;
  $("cek-ongkir").disabled = !/^\d{5}$/.test(draft.pos.trim()) || !rinciKeranjang().length;
  $("pilihan-ongkir").innerHTML = opsiOngkir.map((o) => `
    <label class="opsi-ongkir"><input type="radio" name="ongkir" value="${esc(o.kutip)}"${pilihOngkir && pilihOngkir.kutip === o.kutip ? " checked" : ""}>
      <span>${esc(o.label)}${o.durasi ? `<br><span class="kecil">${esc(o.durasi)}</span>` : ""}</span><strong>${rupiah(o.harga)}</strong></label>`).join("");
}
async function cekOngkir() {
  const rinci = rinciKeranjang();
  if (!rinci.length || !/^\d{5}$/.test(draft.pos.trim())) return;
  $("cek-ongkir").disabled = true;
  $("status-ongkir").textContent = "Menghitung ongkir…";
  try {
    const r = await fetch("/api/ongkir.php", {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ pos: draft.pos.trim(), titik: ongkirInstan ? draft.titik || "" : "", item: rinci.map((i) => ({ id: i.barang.no, v: i.v, qty: i.qty })) })
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
      if (j.manual) { ongkirManual = true; $("status-ongkir").textContent = ""; $("catatan-laci").innerHTML = '<p class="catatan-laci">Ongkir untuk pesanan ini dikonfirmasi penjual lewat WhatsApp. Pilih ekspedisi di bawah.</p>'; }
      else $("status-ongkir").textContent = r.status === 429 ? "Terlalu sering. Coba lagi beberapa menit lagi." : "Ongkir belum bisa dihitung. Coba lagi.";
      renderKeranjang();
      return;
    }
    opsiOngkir = j.layanan || [];
    pilihOngkir = null;
    ongkirKunci = kunciOngkir();
    const catatanInstan = j.instan === "perlu_titik" ? " Pasang titik lokasi di atas untuk melihat ongkir Gojek." : j.instan === "tidak_terjangkau" ? " Gojek tidak tersedia untuk titik ini." : "";
    $("status-ongkir").textContent = "Berat kirim " + (j.berat >= 1000 ? (j.berat / 1000).toLocaleString("id-ID") + " kg" : j.berat + " gram") + "." + catatanInstan + " Pilih kurir:";
  } catch (e) {
    $("status-ongkir").textContent = "Ongkir belum bisa dihitung. Periksa koneksi lalu coba lagi.";
  }
  renderKeranjang();
}
if (PAKAI_DB) {
  fetch("/api/toko.php", { cache: "no-store" }).then((r) => r.json()).then((j) => {
    if (Array.isArray(j.rekening) && j.rekening.length) { TOKO.rekening = j.rekening; if (terkirim) renderKeranjang(); }
  }).catch(() => {});
  fetch("/api/ongkir.php", { cache: "no-store" }).then((r) => r.json()).then((j) => { ongkirAktif = !!j.aktif; ongkirInstan = !!j.instan; ongkirSudahDicek = true; perbaruiInfoOngkir(); renderKeranjang(); }).catch(() => { ongkirSudahDicek = true; perbaruiInfoOngkir(); });
}
/* ---------- pin peta pembeli untuk kurir instan (Gojek); peta OpenStreetMap dimuat hanya saat dibuka ---------- */
let janjiLeaflet = null;
function muatLeaflet() {
  if (window.L) return Promise.resolve();
  if (!janjiLeaflet) janjiLeaflet = new Promise((ok, gagal) => {
    const css = document.createElement("link"); css.rel = "stylesheet"; css.href = "/vendor/leaflet/leaflet.css"; document.head.appendChild(css);
    const s = document.createElement("script"); s.src = "/vendor/leaflet/leaflet.js"; s.onload = ok; s.onerror = gagal; document.head.appendChild(s);
  });
  return janjiLeaflet;
}
function pasangTitik(lat, lng) {
  draft.titik = lat.toFixed(6) + "," + lng.toFixed(6);
  if (petaPembeli) { if (pinPembeli) pinPembeli.setLatLng([lat, lng]); else pinPembeli = L.marker([lat, lng]).addTo(petaPembeli); }
  simpan();
  renderKeranjang();
}
async function bukaPeta() {
  $("panel-peta").hidden = false;
  if (petaPembeli) { petaPembeli.invalidateSize(); return; }
  $("status-titik").textContent = "Memuat peta…";
  try { await muatLeaflet(); } catch (e) { $("status-titik").textContent = "Peta belum bisa dimuat. JNE dan J&T tetap bisa dipilih."; return; }
  L.Icon.Default.imagePath = "/vendor/leaflet/images/";
  const m = /^(-?\d+(?:\.\d+)?),(\d+(?:\.\d+)?)$/.exec(draft.titik || "");
  const awal = m ? [parseFloat(m[1]), parseFloat(m[2])] : [-6.2, 106.85];
  petaPembeli = L.map("peta-pembeli").setView(awal, m ? 17 : 11);
  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "&copy; OpenStreetMap" }).addTo(petaPembeli);
  if (m) pinPembeli = L.marker(awal).addTo(petaPembeli);
  petaPembeli.on("click", (e) => pasangTitik(e.latlng.lat, e.latlng.lng));
  renderKeranjang();
}
function lokasiSaya() {
  if (!navigator.geolocation) { $("status-titik").textContent = "Browser ini tidak bisa membaca lokasi. Ketuk peta saja."; return; }
  $("status-titik").textContent = "Membaca lokasi…";
  navigator.geolocation.getCurrentPosition((p) => {
    pasangTitik(p.coords.latitude, p.coords.longitude);
    if (petaPembeli) petaPembeli.setView([p.coords.latitude, p.coords.longitude], 17);
  }, () => { $("status-titik").textContent = "Lokasi tidak bisa dibaca. Ketuk peta saja."; }, { enableHighAccuracy: true, timeout: 10000 });
}
function hapusTitik() {
  draft.titik = "";
  if (pinPembeli && petaPembeli) { petaPembeli.removeLayer(pinPembeli); pinPembeli = null; }
  simpan();
  renderKeranjang();
}
document.addEventListener("change", (e) => {
  /* jumlah yang diketik langsung, di detail barang dan di keranjang */
  if (e.target.id === "detail-jumlah" && detailP) { detailN = batasiJumlah(detailP, e.target.value); isiDetail(); return; }
  if (e.target.dataset.isiQty) { ubahQty(e.target.dataset.isiQty, Math.max(1, Math.floor(Number(e.target.value)) || 1)); return; }
  if (e.target.name !== "ongkir") return;
  pilihOngkir = opsiOngkir.find((o) => o.kutip === e.target.value) || null;
  renderKeranjang();
});

/* ---------- layar sukses: cara bayar, rekening, bukti transfer, lacak ---------- */
function htmlRekening() {
  const rek = (TOKO.rekening || []).filter((r) => r && r.noRek && r.bank);
  const qr = TOKO.qris.gambar && /^\/?[\w./-]+\.(png|jpe?g|webp)$/i.test(TOKO.qris.gambar) ? TOKO.qris.gambar : "";
  if (!rek.length && !qr) {
    return `<p>Nomor rekening resmi <strong>dikirim penjual lewat WhatsApp ${esc(waTampil)}</strong> setelah ongkir dikonfirmasi. Jangan transfer ke nomor yang tidak dikirim dari WhatsApp itu.</p>`;
  }
  return `<div class="rekening">
    ${rek.map((r) => `<p><strong>${esc(r.bank)}</strong> ${esc(r.noRek)}<br><span class="kecil">a.n. ${esc(r.atasNama || "")}</span>
      <button type="button" class="salin" data-salin="${esc(r.noRek)}">Salin</button></p>`).join("")}
    ${qr ? `<p><img class="qris" src="${esc(qr.startsWith("/") ? qr : "/" + qr)}" alt="QRIS ${esc(TOKO.nama)}" width="220" height="220">${TOKO.qris.atasNama ? `<br><span class="kecil">QRIS a.n. ${esc(TOKO.qris.atasNama)}</span>` : ""}</p>` : ""}
  </div>`;
}
function htmlTerkirim() {
  const t = terkirim;
  const lacak = Object.keys(TOKO.linkLacak || {}).filter((k) => /^https:\/\//.test(TOKO.linkLacak[k]));
  return `<div class="terkirim">
    <p>Pesanan <strong>${esc(t.kode)}</strong> dibuka di WhatsApp.${t.ongkir ? "" : " Total di bawah belum termasuk ongkir."}</p>
    ${htmlRincianBayar(t.bayar, t.jumlah)}
    <p><strong>Langkah berikutnya</strong></p>
    <ol>
      <li>${t.ongkir ? "Kirim pesan yang sudah terisi di WhatsApp, lalu tunggu penjual mengonfirmasi stok." : "Tunggu penjual membalas dengan ongkir dan total bayar."}</li>
      <li>Transfer hanya ke rekening resmi toko berikut:</li>
    </ol>
    ${htmlRekening()}
    <ol start="3"><li>Kirim foto bukti transfer lewat tombol di bawah, sebutkan kode pesanan.</li></ol>
    <a class="merah" href="${esc(waLink("Halo " + TOKO.nama + ", ini bukti transfer untuk pesanan " + t.kode + " sebesar Rp ____. (foto bukti transfer saya lampirkan)"))}" target="_blank" rel="noopener">Kirim bukti transfer</a>
    <p class="kecil">Barang diproses setelah penjual mencocokkan dana masuk di mutasi rekening, bukan dari screenshot saja. Toko tidak pernah meminta kode OTP, PIN, atau data kartu.</p>
    ${lacak.length ? `<p class="kecil">Lacak paket setelah resi dikirim: ${lacak.map((k) => `<a href="${esc(TOKO.linkLacak[k])}" target="_blank" rel="noopener">${esc(k)}</a>`).join(" · ")}</p>` : ""}
  </div>`;
}

/* ---------- laci pesanan ---------- */
let pemicu = null;
function bukaLaci() {
  pemicu = document.activeElement;
  sembunyikanChat();
  $("laci").hidden = false;
  $("halaman").inert = true;
  document.body.classList.add("terkunci");
  $("tutup").focus();
}
function tutupLaci() {
  if ($("laci").hidden) return;
  $("laci").hidden = true;
  $("halaman").inert = false;
  document.body.classList.remove("terkunci");
  if (pemicu && pemicu.focus) pemicu.focus();
  kembalikanChat();
}
$("laci").addEventListener("click", (e) => { if (e.target === $("laci")) tutupLaci(); });

/* ---------- detail produk ---------- */
let detailP = null, detailV = -1, detailN = 1, detailGambar = "", detailFotoManual = false, pemicuDetail = null;
function bukaDetail(id, tanpaHash) {
  const p = cariProduk(id);
  if (!p) return;
  /* dibuka dari "Barang lain": fokus nanti tetap kembali ke tombol awal di etalase */
  if ($("detail").hidden) pemicuDetail = document.activeElement;
  sembunyikanChat();
  detailP = p;
  const tersedia = p.varian.map((a, i) => (a.habis ? -1 : i)).filter((i) => i >= 0);
  detailV = tersedia.length === 1 && p.varian.length === 1 ? tersedia[0] : -1;
  detailN = 1;
  detailGambar = p.fotos[0] || "";
  detailFotoManual = false;
  isiDetail();
  $("detail").hidden = false;
  $("halaman").inert = true;
  document.body.classList.add("terkunci");
  document.querySelector(".kotak-detail").scrollTop = 0;
  $("tutup-detail").focus();
  if (!tanpaHash) history.replaceState(null, "", "#p=" + p.no);
}
function tutupDetail() {
  if ($("detail").hidden) return;
  $("detail").hidden = true;
  if ($("laci").hidden) { $("halaman").inert = false; document.body.classList.remove("terkunci"); }
  if (location.hash.startsWith("#p=")) history.replaceState(null, "", location.pathname + location.search);
  if (pemicuDetail && pemicuDetail.focus && $("laci").hidden) pemicuDetail.focus();
  kembalikanChat();
}
$("detail").addEventListener("click", (e) => { if (e.target === $("detail")) tutupDetail(); });

/* barang lain dari toko: kategori sama, didahulukan yang namanya mirip, lalu yang paling laku */
function barangLain(p, n = 6) {
  const kata = (s) => new Set(s.toLowerCase().split(/[^a-z0-9]+/).filter((w) => w.length > 2 && !/^\d+$/.test(w)));
  const asal = kata(p.name);
  return products.filter((x) => x.id !== p.id && !x.habis && x.fotos.length && x.category === p.category)
    .map((x) => ({ x, mirip: [...kata(x.name)].filter((w) => asal.has(w)).length }))
    .sort((a, b) => b.mirip - a.mirip || b.x.terjual - a.x.terjual || a.x.no - b.x.no)
    .slice(0, n).map((h) => h.x);
}
function htmlGrosir(p, qty) {
  if (!p.grosir.length) return "";
  const angka = (n) => n.toLocaleString("id-ID");
  const baris = [{ min: 1, harga: p.price }, ...p.grosir];
  return `<table class="grosir"><caption>Harga grosir per pcs</caption><tbody>${baris.map((t, i) => {
    const akhir = baris[i + 1] ? baris[i + 1].min - 1 : 0;
    const aktif = qty >= t.min && (!akhir || qty <= akhir);
    return `<tr${aktif ? ' class="aktif"' : ""}><td>${akhir ? angka(t.min) + " – " + angka(akhir) : "Mulai " + angka(t.min)} pcs</td><td>${rupiah(t.harga)}</td></tr>`;
  }).join("")}</tbody></table>`;
}
function isiDetail() {
  const p = detailP;
  if (!p) return;
  const av = detailV >= 0 ? p.varian[detailV] : null;
  const perluVarian = p.varian.length && !av;
  const gambar = detailFotoManual ? detailGambar : ((av && av.foto) || detailGambar);
  const foto = gambar
    ? imgTag(gambar, p.name + (av ? " " + av.nama : ""), { cepat: true, kecil: false, w: 720, h: 720 })
    : `<div class="tanpa-foto besar">${senirupa(p.category)}<span class="menyusul">Foto menyusul</span>${WA_OK
        ? `<a href="${esc(waLink("Halo " + TOKO.nama + ", boleh minta foto " + p.name + " (kode " + p.no + ")?"))}" target="_blank" rel="noopener">Minta foto</a>` : ""}</div>`;
  const thumbs = p.fotos.length > 1
    ? `<div class="thumbs">${p.fotos.slice(0, 8).map((f, i) => `<button type="button" class="thumb ${f === gambar ? "aktif" : ""}" data-foto="${i}" aria-label="Foto ${i + 1}">${imgTag(f, "", { w: 64, h: 64 })}</button>`).join("")}</div>` : "";
  const videoYt = linkYt(p) ? `<p class="video-yt">Ingin penjelasan lengkap dan melihat produknya? <a href="${esc(linkYt(p))}" target="_blank" rel="noopener">Tonton videonya di YouTube</a></p>` : "";
  const video = [linkIg(p) ? `<a class="tombol-ghost" href="${esc(linkIg(p))}" target="_blank" rel="noopener">Video di Instagram</a>` : "",
    linkFb(p) ? `<a class="tombol-ghost" href="${esc(linkFb(p))}" target="_blank" rel="noopener">Video di Facebook</a>` : ""].join("");
  const satuan = hargaSatuan(p, av ? av.nama : "", detailN);
  const hargaSekarang = av ? av.harga : satuan < p.price ? satuan : null;
  const hargaHtml = hargaSekarang
    ? `<p class="harga">${rupiah(hargaSekarang)}</p>${av && av.coret ? `<p class="harga-lama"><span class="coret">${rupiah(av.coret)}</span></p>` : ""}`
    : blokHarga(p);
  const stokVarian = av && av.stok && av.stok <= 5 ? `<p class="petunjuk">Stok tinggal ${av.stok} (data toko ${esc(fmtTanggal(p.diambil) || "terakhir")}). Dikonfirmasi penjual.</p>` : "";
  const spekBaris = [["Merek", p.spek.merek], ["Nomor izin edar", p.izin], ["Asal produk", p.spek.asal], ["Dikirim dari", p.spek.dari], ["Kategori", p.category], ["Kode barang", p.no]]
    .filter(([, v]) => v);
  const ulasanHtml = p.ulasanPilihan.length ? `
    <section class="ulasan-blok"><h3>Ulasan pembeli di Shopee</h3>
      ${p.ulasanPilihan.map((u) => `<div class="ulasan"><div class="ulasan-kepala"><span class="bintang">${"★".repeat(Math.max(0, Math.min(5, u.bintang)))}<span class="abu">${"★".repeat(5 - Math.max(0, Math.min(5, u.bintang)))}</span></span> <strong>${esc(u.nama || "Pembeli Shopee")}</strong> <span class="kecil">${esc(fmtTanggal(u.tanggal))}</span></div><p>${esc(u.teks).replace(/\n/g, "<br>")}</p></div>`).join("")}
      <p class="kecil">Menampilkan ${p.ulasanPilihan.length} dari ${p.ulasan || p.ulasanPilihan.length} ulasan. Sumber: toko Shopee Aneka Medica${p.diambil ? ", diambil " + esc(fmtTanggal(p.diambil)) : ""}.</p>
    </section>` : "";
  const lain = barangLain(p);
  $("isi-detail").innerHTML = `
    <div class="detail-grid">
      <div class="detail-foto">${foto}${thumbs}</div>
      <div class="detail-info">
        <div class="kecil">${esc(p.category)} · Kode ${p.no}</div>
        <h2 id="judul-detail">${esc(p.name)}</h2>
        ${sosial(p)}
        ${hargaHtml}
        ${p.izin ? `<p class="izin">Izin edar: <strong>${esc(p.izin)}</strong></p>` : ""}
        ${htmlGrosir(p, detailN)}
        ${p.varian.length ? `<div class="pilih-varian" role="group" aria-label="Pilih ${esc(p.tier.join(" / ") || "varian")}">
          <div class="kecil">Pilih ${esc((p.tier.join(" / ") || "varian").toLowerCase())}</div>
          <div class="daftar-varian">${p.varian.map((a, i) => `<button type="button" class="varian ${i === detailV ? "aktif" : ""} ${a.habis ? "habis" : ""}" data-varian="${i}" aria-pressed="${i === detailV}" ${a.habis ? "disabled" : ""}>${esc(a.nama)}${a.habis ? " (habis)" : ""}</button>`).join("")}</div>
        </div>` : ""}
        ${stokVarian}
        <div class="baris jumlah-detail"><span class="kecil">Jumlah</span>
          <button type="button" data-detail-n="-1" aria-label="Kurangi jumlah">−</button><input class="isi-jumlah" type="number" inputmode="numeric" min="1" max="${maksJumlah(p)}" value="${detailN}" id="detail-jumlah" aria-label="Jumlah"><button type="button" data-detail-n="1" aria-label="Tambah jumlah">+</button>
        </div>
        ${p.grosir.length && detailN > 1 ? `<p class="petunjuk">Total ${rupiah(satuan * detailN)} untuk ${detailN.toLocaleString("id-ID")} pcs. Stok jumlah besar dikonfirmasi penjual.</p>` : ""}
        <div class="aksi-detail">
          <button class="merah" type="button" id="detail-tambah" ${perluVarian || p.habis ? "disabled" : ""}>${p.habis ? "Stok habis" : "Masukkan pesanan"}</button>
          ${tombolLove(p)}
        </div>
        ${perluVarian && !p.habis ? `<p class="petunjuk">Pilih varian dulu.</p>` : ""}
        <div class="aksi-sekunder">
          ${WA_OK ? `<a class="tombol-ghost" href="${esc(waLink("Halo " + TOKO.nama + ", saya tanya barang ini: " + p.name + " (kode " + p.no + (av ? ", varian " + av.nama : "") + ") " + location.origin + "/#p=" + p.no))}" target="_blank" rel="noopener">Tanya lewat WhatsApp</a>` : ""}
          <button type="button" class="tombol-ghost" id="bagikan">Bagikan</button>
        </div>
        ${videoYt}
        ${video ? `<div class="video-link"><div class="kecil">Lihat video barang ini</div>${video}</div>` : ""}
        ${p.tes ? `<p class="peringatan">Alat tes cepat: gunakan sesuai petunjuk pemakaian dan konsultasikan hasil dengan tenaga kesehatan.</p>` : ""}
      </div>
    </div>
    <div class="detail-bawah">
      ${p.deskripsi ? `<details class="deskripsi" open><summary>Deskripsi</summary><p>${esc(p.deskripsi).replace(/\n/g, "<br>")}</p></details>` : ""}
      <details class="deskripsi"><summary>Spesifikasi</summary><dl class="spek">${spekBaris.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join("")}</dl></details>
      ${lain.length ? `<section class="barang-lain"><h3>Barang lain dari toko</h3><div class="lain-daftar">${lain.map((x) => `
        <button type="button" class="lain" data-detail="${x.id}">${imgTag(x.fotos[0], "", { w: 160, h: 160, seni: x.category })}<span class="lain-nama">${esc(x.name)}</span><strong>${hargaTampil(x)}</strong></button>`).join("")}</div></section>` : ""}
      ${ulasanHtml}
      ${WA_OK ? `<p class="kecil">Sudah membeli? <a href="${esc(waLink("Halo " + TOKO.nama + ", saya mau memberi ulasan untuk " + p.name + " (kode " + p.no + ").\nKode pesanan: AM-\nBintang (1-5): \nUlasan: "))}" target="_blank" rel="noopener">Kirim ulasan lewat WhatsApp</a>. Ulasan dicek penjual sebelum ditampilkan.</p>` : ""}
      <p class="kecil">Harga, stok, dan varian dapat berubah dan dikonfirmasi penjual sebelum transfer.</p>
    </div>`;
}
function toggleLove(id) {
  if (favorit.has(id)) favorit.delete(id); else favorit.add(id);
  simpan();
  const on = favorit.has(id);
  document.querySelectorAll(`[data-love="${id}"]`).forEach((b) => { b.classList.toggle("aktif", on); b.setAttribute("aria-pressed", on); });
  if (category === "Favorit") renderEtalase();
  else { renderMenu(); if (!$("sorotan").hidden) renderFavorit(); }
}

/* ---------- kirim ke WhatsApp ---------- */
function kodePesanan() {
  const d = new Date();
  const dua = (n) => String(n).padStart(2, "0");
  const huruf = "ABCDEFGHJKLMNPQRSTUVWXYZ";
  return "AM-" + dua(d.getFullYear() % 100) + dua(d.getMonth() + 1) + dua(d.getDate()) + "-" +
    dua(d.getHours()) + dua(d.getMinutes()) + dua(d.getSeconds()) + huruf[Math.floor(Math.random() * huruf.length)] + huruf[Math.floor(Math.random() * huruf.length)];
}
/* Catat pesanan di database dulu supaya kode berurutan dan harga mengikuti database.
   Kalau server gagal, pesanan tetap dikirim ke WhatsApp dengan kode dari browser. */
async function catatPesanan(rinci) {
  const r = await fetch("/api/pesanan.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      item: rinci.map((i) => ({ id: i.barang.no, v: i.v, qty: i.qty })),
      penerima: { nama: draft.name, telepon: draft.phone, alamat: draft.address, kecamatan: draft.kecamatan, kota: draft.city, pos: draft.pos },
      kurir: pilihOngkir ? pilihOngkir.label : draft.courier, kutip: pilihOngkir ? pilihOngkir.kutip : "",
      catatan: draft.note, invoice: TOKO.layaniInvoice && draft.invoice,
      namaInvoice: draft.invoiceName, voucher: draft.voucher
    })
  });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) {
    const e = new Error(j.error || "HTTP " + r.status);
    e.status = r.status;
    e.ongkir = j.ongkir === "ulang";
    throw e;
  }
  return j;
}
let sedangKirim = false;
async function kirimWhatsApp() {
  if (kekurangan().length || sedangKirim) return;
  const rinci = rinciKeranjang();
  /* tab WhatsApp dibuka sekarang (masih dalam klik) supaya tidak diblokir browser saat menunggu server */
  const tab = window.open("", "_blank");
  let kode = "", baris = rinci.map((i) => ({ no: i.barang.no, nama: i.barang.name, v: i.v, qty: i.qty, harga: i.harga }));
  if (PAKAI_DB) {
    sedangKirim = true;
    $("kirim").disabled = true;
    $("petunjuk").textContent = "Mencatat pesanan…";
    try {
      const hasil = await catatPesanan(rinci);
      kode = hasil.kode;
      baris = hasil.item.map((i) => ({ no: i.id, nama: i.nama, v: i.varian, qty: i.qty, harga: i.harga }));
    } catch (e) {
      console.warn("pesanan tidak tercatat di server:", e);
      if (e.ongkir) {
        if (tab) tab.close();
        sedangKirim = false;
        opsiOngkir = []; pilihOngkir = null; ongkirKunci = "";
        renderKeranjang();
        $("petunjuk").textContent = "Ongkir sudah berubah. Tekan Cek ongkir lagi, lalu pilih kurir.";
        return;
      }
      if (e.status === 409 || e.status === 422) {
        if (tab) tab.close();
        sedangKirim = false;
        renderKeranjang();
        $("petunjuk").textContent = "Ada barang yang stoknya habis atau sudah berubah. Muat ulang halaman, lalu periksa keranjang.";
        return;
      }
    }
    sedangKirim = false;
  }
  const ongkirFix = kode && pilihOngkir ? pilihOngkir : null;
  if (!kode) kode = kodePesanan();
  const subtotal = baris.reduce((t, i) => t + i.harga * i.qty, 0);
  const potongan = hitungPotongan(subtotal);
  const bayar = hitungBayar(subtotal, potongan, ongkirFix);
  const teks = [
    "Halo " + TOKO.nama + ", saya mau pesan.",
    "Kode pesanan: " + kode,
    "",
    ...baris.map((i, n) => (n + 1) + ". [" + i.no + "] " + i.nama + (i.v ? " (" + i.v + ")" : "") + " x" + i.qty + " — " + rupiah(i.harga * i.qty)),
    "",
    "Rincian pembayaran",
    "Subtotal pesanan: " + rupiah(bayar.subtotal),
    "Subtotal pengiriman: " + (bayar.ongkir ? rupiah(bayar.ongkir.harga) : "mohon info ongkir"),
    potongan ? "Voucher diskon " + bayar.kodeVoucher + ": -" + rupiah(potongan) + " (mohon dikonfirmasi)" : null,
    labelTotal(bayar) + ": " + rupiah(bayar.total) + (bayar.ongkir ? "" : " (belum termasuk ongkir)"),
    draft.voucher.trim() && !potongan ? "Kode voucher: " + draft.voucher.trim().toUpperCase() + " (mohon dicek)" : null,
    "",
    "Ekspedisi: " + (ongkirFix ? ongkirFix.label : draft.courier),
    "Penerima: " + draft.name.trim() + " (" + draft.phone.trim() + ")",
    "Alamat: " + draft.address.trim() + ", Kec. " + draft.kecamatan.trim() + ", " + draft.city.trim() + " " + draft.pos.trim(),
    TOKO.layaniInvoice && draft.invoice ? "Invoice: ya, atas nama " + draft.invoiceName.trim() : null,
    draft.note.trim() ? "Catatan: " + draft.note.trim() : null,
    "",
    ongkirFix ? ((TOKO.rekening || []).length ? "Mohon konfirmasi stok. Setelah transfer ke rekening yang tertera di web, saya kirim foto bukti transfer di chat ini." : "Mohon kirim nomor rekening untuk transfer. Setelah transfer, saya kirim foto bukti transfer di chat ini.")
      : "Mohon info ongkir dan total bayar. Setelah transfer, saya kirim foto bukti transfer di chat ini."
  ].filter((b) => b !== null).join("\n");
  if (tab) { tab.opener = null; tab.location.href = waLink(teks); }
  else location.href = waLink(teks);
  terkirim = { kode, ongkir: !!ongkirFix, bayar, jumlah: baris.reduce((t, i) => t + i.qty, 0) };
  renderKeranjang();
  document.querySelector(".isi-laci").scrollTop = 0;
}

/* ---------- chat asisten AI (butuh server PHP; lihat PANDUAN_HOSTINGER.md) ---------- */
const chatRiwayat = [];
let chatSibuk = false;
let chatBalik = false; /* chat ditutup sementara saat detail/laci dibuka, lalu dibuka lagi */
function chatTambah(peran, teks) {
  const el = document.createElement("div");
  el.className = "gelembung " + peran;
  el.textContent = teks;
  $("chat-isi").appendChild(el);
  $("chat-isi").scrollTop = $("chat-isi").scrollHeight;
  return el;
}
function bukaChat() {
  $("chat-panel").hidden = false;
  $("chat-buka").hidden = true;
  if (!$("chat-isi").children.length) {
    chatTambah("bot", "Halo, saya asisten AI " + TOKO.nama + ". Saya bisa membantu info barang, varian, dan cara pesan. Untuk harga final, stok, dan pembayaran, penjual yang mengonfirmasi. Saya tidak bisa memberi saran medis.");
  }
  $("chat-input").focus();
}
function sembunyikanChat() {
  if ($("chat-panel").hidden) return;
  chatBalik = true;
  tutupChat();
}
function kembalikanChat() {
  if (chatBalik && $("detail").hidden && $("laci").hidden) { chatBalik = false; bukaChat(); }
}
function tutupChat() { $("chat-panel").hidden = true; $("chat-buka").hidden = !TOKO.chat.endpoint; }
async function kirimChat(teks) {
  if (chatSibuk || !teks.trim()) return;
  chatSibuk = true;
  chatTambah("saya", teks);
  chatRiwayat.push({ peran: "user", teks });
  const tunggu = chatTambah("bot", "Mengetik…");
  try {
    const r = await fetch(TOKO.chat.endpoint, {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ pesan: teks.slice(0, 500), riwayat: chatRiwayat.slice(-9, -1) })
    });
    const d = await r.json().catch(() => ({}));
    if (!r.ok || !d.jawaban) throw new Error(d.error || "gagal");
    d.jawaban = String(d.jawaban).replace(/\*\*(.+?)\*\*/g, "$1").replace(/^#+\s*/gm, "");
    tunggu.textContent = d.jawaban;
    chatRiwayat.push({ peran: "model", teks: d.jawaban });
    /* "Kode 123" di jawaban AI menjadi tombol yang membuka barangnya */
    const kode = [...new Set([...d.jawaban.matchAll(/kode\s*(\d{1,4})/gi)].map((m) => m[1]))].filter((k) => cariProduk(k)).slice(0, 4);
    if (kode.length) {
      const wadah = document.createElement("div");
      wadah.className = "chat-chip";
      kode.forEach((k) => {
        const b = document.createElement("button");
        b.type = "button";
        b.dataset.chatDetail = k;
        b.textContent = "Lihat Kode " + k + ": " + cariProduk(k).name.slice(0, 28);
        wadah.appendChild(b);
      });
      $("chat-isi").appendChild(wadah);
      $("chat-isi").scrollTop = $("chat-isi").scrollHeight;
    }
  } catch (e) {
    tunggu.textContent = "Maaf, asisten sedang tidak bisa menjawab." + (WA_OK ? " Silakan lanjut lewat WhatsApp penjual." : "");
  }
  chatSibuk = false;
}
$("chat-form").addEventListener("submit", (e) => {
  e.preventDefault();
  const t = $("chat-input").value;
  $("chat-input").value = "";
  kirimChat(t);
});
$("chat-buka").addEventListener("click", bukaChat);
$("chat-tutup").addEventListener("click", tutupChat);
$("chat-wa").addEventListener("click", () => {
  if (!WA_OK) return;
  const ringkas = chatRiwayat.filter((x) => x.peran === "user").slice(-3).map((x) => "- " + x.teks).join("\n");
  window.open(waLink("Halo " + TOKO.nama + ", saya lanjut dari chat di web.\n" + ringkas), "_blank", "noopener");
});

/* ---------- event ---------- */
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") { if (!$("detail").hidden) tutupDetail(); else if (!$("laci").hidden) tutupLaci(); else if (!$("chat-panel").hidden) tutupChat(); }
});
document.body.addEventListener("click", (e) => {
  const t = e.target.closest("button");
  if (!t) return;
  if (t.dataset.tambah) tambah(t.dataset.tambah);
  else if (t.dataset.chatDetail) bukaDetail(t.dataset.chatDetail);
  else if (t.dataset.detail) bukaDetail(t.dataset.detail);
  else if (t.dataset.love) toggleLove(t.dataset.love);
  else if (t.dataset.varian !== undefined && t.closest("#detail")) { detailV = Number(t.dataset.varian); detailFotoManual = false; isiDetail(); }
  else if (t.dataset.foto !== undefined && t.closest("#detail")) { detailGambar = detailP.fotos[Number(t.dataset.foto)] || detailGambar; detailFotoManual = true; isiDetail(); }
  else if (t.dataset.detailN) { detailN = batasiJumlah(detailP, detailN + Number(t.dataset.detailN)); isiDetail(); }
  else if (t.id === "detail-tambah") {
    const a = detailV >= 0 ? detailP.varian[detailV] : null;
    if (detailP && !detailP.habis && !(detailP.varian.length && !a)) { tambah(detailP.id, a ? a.nama : "", detailN); tutupDetail(); bukaLaci(); }
  }
  else if (t.id === "bagikan") {
    const u = location.origin + "/#p=" + detailP.no;
    if (navigator.share) navigator.share({ title: detailP.name, url: u }).catch(() => {});
    else window.open("https://wa.me/?text=" + encodeURIComponent(detailP.name + " " + u), "_blank", "noopener");
  }
  else if (t.id === "tutup-detail") tutupDetail();
  else if (t.dataset.salin) { navigator.clipboard && navigator.clipboard.writeText(t.dataset.salin).then(() => { t.textContent = "Tersalin"; }).catch(() => { t.textContent = "Salin manual"; }); }
  else if (t.dataset.lebih) { batasDatar += 24; renderEtalase(); }
  else if (t.dataset.grup) { const n = t.dataset.grup; if (grupTerbuka.has(n)) grupTerbuka.delete(n); else grupTerbuka.add(n); renderEtalase(); }
  else if (t.dataset.kategori) {
    category = t.dataset.kategori;
    batasDatar = 24;
    renderEtalase();
    $("etalase").scrollIntoView({ behavior: kurangGerak.matches ? "auto" : "smooth" });
  } else if (t.dataset.slide) { slide = Number(t.dataset.slide); renderBanner(); }
  else if (t.dataset.qty) {
    const baris = lines.find((l) => kunciBaris(l) === t.dataset.qty);
    if (baris) ubahQty(t.dataset.qty, baris.qty + Number(t.dataset.ubah));
  } else if (t.dataset.hapus) ubahQty(t.dataset.hapus, 0);
  else if (t.id === "buka") bukaLaci();
  else if (t.id === "tutup") tutupLaci();
  else if (t.id === "kirim") kirimWhatsApp();
  else if (t.id === "pakai-voucher") pakaiVoucher();
  else if (t.id === "cek-ongkir") cekOngkir();
  else if (t.id === "buka-peta") bukaPeta();
  else if (t.id === "lokasi-saya") { bukaPeta().then(lokasiSaya); }
  else if (t.id === "hapus-titik") hapusTitik();
  else if (t.id === "naik") window.scrollTo({ top: 0, behavior: kurangGerak.matches ? "auto" : "smooth" });
  else if (t.id === "kosongkan") { lines = []; terkirim = null; voucherAktif = null; simpan(); renderKeranjang(); }
  else if (t.id === "reset-filter") { query = ""; urut = ""; hargaMin = hargaMaks = 0; hanyaTersedia = false; category = "Semua"; $("cari").value = ""; $("urut").value = ""; $("hmin").value = ""; $("hmaks").value = ""; $("tersedia").checked = false; batasDatar = 24; renderEtalase(); }
});

const BIDANG = { nama: "name", telepon: "phone", alamat: "address", kecamatan: "kecamatan", kota: "city", pos: "pos", kurir: "courier", catatan: "note", "nama-invoice": "invoiceName", voucher: "voucher" };
Object.keys(BIDANG).forEach((id) => {
  const el = $(id);
  if (id === "kurir" && !TOKO.kurir.includes(draft.courier)) draft.courier = TOKO.kurir[0];
  el.value = draft[BIDANG[id]] || "";
  el.addEventListener("input", () => {
    draft[BIDANG[id]] = id === "pos" ? (el.value = el.value.replace(/\D/g, "")) : el.value;
    if (id === "voucher") { voucherAktif = null; $("status-voucher").textContent = ""; }
    simpan();
    renderKeranjang();
  });
});
$("invoice").checked = !!draft.invoice;
$("label-nama-invoice").hidden = !draft.invoice;
$("invoice").addEventListener("change", (e) => {
  draft.invoice = e.target.checked;
  $("label-nama-invoice").hidden = !draft.invoice;
  simpan();
  renderKeranjang();
});

let tundaCari = 0;
$("cari").addEventListener("input", (e) => {
  query = e.target.value; batasDatar = 24;
  clearTimeout(tundaCari); tundaCari = setTimeout(renderEtalase, 120);
});
if (!TOKO.tampilRatingBarang) { const o = $("urut").querySelector('option[value="rating"]'); if (o) o.remove(); }
$("urut").addEventListener("change", (e) => { urut = e.target.value; batasDatar = 24; renderEtalase(); });
$("hmin").addEventListener("change", (e) => { hargaMin = Number(String(e.target.value).replace(/\D/g, "")) || 0; renderEtalase(); });
$("hmaks").addEventListener("change", (e) => { hargaMaks = Number(String(e.target.value).replace(/\D/g, "")) || 0; renderEtalase(); });
$("tersedia").addEventListener("change", (e) => { hanyaTersedia = e.target.checked; renderEtalase(); });
window.addEventListener("scroll", () => { $("naik").hidden = window.scrollY < 600; }, { passive: true });
window.addEventListener("hashchange", () => {
  const m = /^#p=(\d+)$/.exec(location.hash);
  if (m && cariProduk(m[1])) bukaDetail(m[1], true);
});

/* ---------- mulai ---------- */
renderToko();
renderMenu(); /* tempat kategori dan menu disiapkan sebelum data datang, supaya halaman tidak loncat */
muatProduk().then(() => {
  renderTambahan();
  renderTitik();
  renderBanner();
  renderEtalase();
  renderKeranjang();
  mulaiTimer();
  const m = /^#p=(\d+)$/.exec(location.hash);
  if (m && cariProduk(m[1])) bukaDetail(m[1], true);
}).catch((e) => {
  console.error("data/produk.json gagal dimuat:", e);
  $("banner").hidden = true;
  $("daftar").innerHTML = '<p>Daftar barang belum bisa dimuat. Muat ulang halaman' + (WA_OK ? ', atau hubungi penjual lewat WhatsApp.' : '.') + '</p>';
});
