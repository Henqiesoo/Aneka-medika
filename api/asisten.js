/*
 * api/chat.js - server chat asisten AI versi Vercel (padanan api/chat.php untuk Hostinger).
 * API key TIDAK ada di file ini: dibaca dari Environment Variable Vercel bernama GEMINI_API_KEY.
 * Katalog dan aturan dibaca dari situs sendiri (/data/produk.json dan /api/prompt_sistem.txt).
 */
const MODEL = process.env.GEMINI_MODEL || "gemini-3.5-flash-lite";
const BATAS_10MNT = 20;           // per alamat IP, per instans server
const BATAS_HARI_GLOBAL = 300;    // per instans server; batas utama tetap kuota di Google AI Studio

const jejak = new Map();          // ip -> [waktu]
let hariIni = "", jumlahHari = 0;
let cache = { waktu: 0, produk: null, prompt: "" };

const rp = (n) => "Rp" + String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
const BUANG = new Set(["yang", "dan", "ada", "apa", "untuk", "buat", "saya", "mau", "cari", "berapa", "harga", "ini", "itu", "dong", "kak", "min", "gan", "bisa", "tidak", "gak", "nggak", "di", "ke", "dari", "dengan", "atau", "juga", "yg", "utk", "sama", "beli", "jual", "ready", "stok", "barang", "produk"]);
const kataKunci = (t) => [...new Set(t.toLowerCase().replace(/[^a-z0-9\s]+/g, " ").split(/\s+/).filter((w) => w.length >= 3 && !BUANG.has(w)))];

function bangunKonteks(produk, pertanyaan) {
  const kunci = kataKunci(pertanyaan);
  let daftar = "";
  const skor = [];
  produk.forEach((p, i) => {
    daftar += `[${p.kode}] ${p.nama} | ${p.kategori} | ${rp(p.harga)}${p.hargaMaks ? "-" + rp(p.hargaMaks) : ""}${p.habis ? " | HABIS" : ""}\n`;
    const nama = p.nama.toLowerCase(), lain = (p.kategori + " " + ((p.spek || {}).merek || "")).toLowerCase(), desk = (p.deskripsi || "").slice(0, 1500).toLowerCase();
    let s = 0;
    for (const k of kunci) { if (nama.includes(k)) s += 3; if (lain.includes(k)) s += 2; if (desk.includes(k)) s += 1; }
    if (/kode/i.test(pertanyaan) && new RegExp("\\b" + p.kode + "\\b").test(pertanyaan)) s += 10;
    if (s > 0) skor.push([i, s + Math.min(2, (p.terjual || 0) / 500)]);
  });
  skor.sort((a, b) => b[1] - a[1]);
  const detail = skor.slice(0, 10).map(([i]) => {
    const p = produk[i], b = [`KODE ${p.kode}: ${p.nama}`, `Kategori: ${p.kategori}`,
      `Harga: ${rp(p.harga)}${p.hargaMaks ? " sampai " + rp(p.hargaMaks) : ""}${p.habis ? " (STOK HABIS)" : ""}`];
    if (p.varian && p.varian.length) b.push("Varian: " + p.varian.filter((v) => !v.arsip).slice(0, 20).map((v) => v.nama + (v.harga ? " " + rp(v.harga) : "") + (v.habis ? " (habis)" : "")).join("; "));
    const sp = p.spek || {};
    if (sp.merek) b.push("Merek: " + sp.merek);
    if (sp.asal) b.push("Asal: " + sp.asal);
    /* rating per barang tidak diberikan ke AI: di etalase juga disembunyikan (21 Des 2026) */
    if (false && p.rating) b.push(`Rating di Shopee: ${p.rating} dari ${p.jumlahUlasan || 0} ulasan`);
    if (p.terjual) b.push(`Terjual di Shopee: ${p.terjual}${p.terjualPlus ? "+" : ""}`);
    if (p.deskripsi) b.push("Deskripsi penjual: " + p.deskripsi.slice(0, 700).replace(/\s+/g, " "));
    return b.join("\n");
  }).join("\n---\n");
  return "DAFTAR SEMUA BARANG (kode | nama | kategori | harga):\n" + daftar +
    "\nDETAIL BARANG YANG PALING COCOK DENGAN PERTANYAAN:\n" + (detail || "(tidak ada yang cocok; gunakan daftar di atas atau tanyakan kebutuhan pembeli)") + "\n";
}

async function muatData(asal) {
  if (cache.produk && Date.now() - cache.waktu < 10 * 60 * 1000) return cache;
  let pr = "";
  try { pr = require("fs").readFileSync(require("path").join(__dirname, "prompt_sistem.txt"), "utf8"); } catch (e) { pr = ""; }
  const [d, prWeb] = await Promise.all([
    fetch(asal + "/data/produk.json").then((r) => r.json()),
    pr ? Promise.resolve("") : fetch(asal + "/api/prompt_sistem.txt").then((r) => (r.ok ? r.text() : ""))
  ]);
  pr = pr || prWeb;
  if (!pr.trim()) throw new Error("aturan asisten tidak ditemukan");
  cache = { waktu: Date.now(), produk: (d.produk || []).filter((p) => !p.arsip), prompt: pr };
  return cache;
}

function bolehLewat(ip) {
  const now = Date.now(), hari = new Date().toISOString().slice(0, 10);
  if (hari !== hariIni) { hariIni = hari; jumlahHari = 0; }
  if (jumlahHari >= BATAS_HARI_GLOBAL) return false;
  const t = (jejak.get(ip) || []).filter((x) => x > now - 600000);
  if (t.length >= BATAS_10MNT) return false;
  t.push(now); jejak.set(ip, t); jumlahHari++;
  return true;
}

module.exports = async (req, res) => {
  res.setHeader("Cache-Control", "no-store");
  res.setHeader("X-Content-Type-Options", "nosniff");
  if (req.method !== "POST") return res.status(405).json({ error: "metode" });
  const key = process.env.GEMINI_API_KEY;
  if (!key) return res.status(503).json({ error: "belum dikonfigurasi" });

  // hanya dari situs sendiri
  const proto = req.headers["x-forwarded-proto"] === "http" ? "http" : "https";
  const asal = proto + "://" + req.headers.host;
  const izin = (process.env.ALLOWED_ORIGIN || asal).replace(/\/$/, "");
  if ((req.headers.origin || "").replace(/\/$/, "") !== izin) return res.status(403).json({ error: "asal tidak diizinkan" });

  const ip = String(req.headers["x-forwarded-for"] || "").split(",")[0].trim() || "?";
  if (!bolehLewat(ip)) return res.status(429).json({ error: "batas pemakaian" });

  const body = typeof req.body === "string" ? JSON.parse(req.body || "{}") : (req.body || {});
  const pesan = String(body.pesan || "").trim();
  if (!pesan || pesan.length > 500) return res.status(400).json({ error: "pesan tidak valid" });
  const riwayat = (Array.isArray(body.riwayat) ? body.riwayat : []).slice(-8)
    .map((r) => ({ peran: r && r.peran === "model" ? "model" : "user", teks: String((r && r.teks) || "").trim().slice(0, 500) }))
    .filter((r) => r.teks);

  try {
    const data = await muatData(asal);
    const cari = pesan + " " + riwayat.filter((r) => r.peran === "user").map((r) => r.teks).join(" ");
    const sistem = data.prompt + "\n\n" + bangunKonteks(data.produk, cari);
    const isi = riwayat.map((r) => ({ role: r.peran, parts: [{ text: r.teks }] }));
    isi.push({ role: "user", parts: [{ text: pesan }] });
    const ctrl = new AbortController();
    const waktuHabis = setTimeout(() => ctrl.abort(), 20000);
    const r = await fetch(`https://generativelanguage.googleapis.com/v1beta/models/${MODEL.replace(/[^\w.-]/g, "")}:generateContent`, {
      method: "POST", signal: ctrl.signal,
      headers: { "Content-Type": "application/json", "x-goog-api-key": key },
      body: JSON.stringify({ systemInstruction: { parts: [{ text: sistem }] }, contents: isi, generationConfig: { maxOutputTokens: 600, temperature: 0.3 } })
    });
    clearTimeout(waktuHabis);
    const j = await r.json().catch(() => ({}));
    let jawaban = (((((j.candidates || [])[0] || {}).content || {}).parts || [])[0] || {}).text || "";
    if (!r.ok || !jawaban.trim()) {
      console.error("gemini", r.status, ((j.error || {}).status) || "", ((j.error || {}).message || "").slice(0, 200));
      return res.status(502).json({ error: "asisten tidak tersedia" });
    }
    jawaban = jawaban.trim().replace(/\*\*(.+?)\*\*/gs, "$1").replace(/^#+\s*/gm, "").replace(/^\s*\*\s+/gm, "- ");
    return res.status(200).json({ jawaban: jawaban.slice(0, 1500) });
  } catch (e) {
    console.error("asisten", e && e.message, e && e.cause && e.cause.code);
    return res.status(502).json({ error: "asisten tidak tersedia" });
  }
};
