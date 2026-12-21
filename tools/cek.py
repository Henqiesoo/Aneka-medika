#!/usr/bin/env python3
"""Pemeriksaan sebelum commit/tayang:  python3 tools/cek.py
Memeriksa: data barang (data/produk.json), nomor WA tertanam di file selain config.js,
dan kata sandi/API key yang tidak sengaja ikut tersimpan. Keluar dengan kode 1 bila ada KESALAHAN."""
import json, re, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
salah, peringatan = [], []

# ---- data barang ----
f = ROOT / "data" / "produk.json"
if not f.exists():
    salah.append("data/produk.json belum ada (jalankan: python3 tools/bangun_data.py)")
else:
    d = json.loads(f.read_text(encoding="utf-8"))
    P = d["produk"]
    kat = {"Stetoskop", "Alat ukur", "Lab & reagen", "Alat bantu", "P3K & luka", "Lainnya"}
    kode, nama = {}, {}
    for p in P:
        k = p["kode"]
        if k in kode: salah.append(f"kode ganda: {k}")
        kode[k] = 1
        if not p.get("nama"): salah.append(f"kode {k}: nama kosong")
        if p.get("kategori") not in kat: salah.append(f"kode {k}: kategori tidak dikenal ({p.get('kategori')})")
        if not (p.get("harga", 0) > 0): salah.append(f"kode {k}: harga kosong")
        harga_v = [v["harga"] for v in p.get("varian", []) if not v.get("habis") and v.get("harga")]
        if harga_v and min(harga_v) != p["harga"]: peringatan.append(f"kode {k} {p['nama'][:30]}: harga ({p['harga']}) bukan harga varian terendah ({min(harga_v)})")
        if not p.get("foto"): peringatan.append(f"kode {k} {p['nama'][:40]}: tanpa foto")
        for ft in p.get("foto", []) + [v.get("foto") for v in p.get("varian", []) if v.get("foto")]:
            if ft and not ft.startswith(("s:", "t:")) and not (ROOT / ft).exists(): salah.append(f"kode {k}: foto tidak ada di folder: {ft}")
        nm = re.sub(r"[^a-z0-9]", "", p["nama"].lower())
        if nm in nama: peringatan.append(f"nama ganda: kode {k} dan {nama[nm]} ({p['nama'][:40]})")
        nama[nm] = k
        if p.get("terjual") and p["terjual"] < 0: salah.append(f"kode {k}: terjual negatif")
        if p.get("rating") and not (0 < p["rating"] <= 5): salah.append(f"kode {k}: rating di luar 1-5")
    print(f"{len(P)} barang diperiksa.")

# ---- nomor WA tertanam di luar config.js ----
pola_wa = re.compile(r"(?<!\d)(62[1-9]\d{8,11}|0\s?8\d{2}[-\s]?\d{3,4}[-\s]?\d{3,5})(?!\d)")
for nama_f in ["index.html", "app.js", "kebijakan.html", "api/chat.php", "api/prompt_sistem.txt", "tools/bangun_data.py"]:
    p = ROOT / nama_f
    if p.exists():
        for i, baris in enumerate(p.read_text(encoding="utf-8").splitlines(), 1):
            if pola_wa.search(baris): salah.append(f"nomor telepon tertanam: {nama_f}:{i} (pindahkan ke config.js)")

# ---- rahasia ----
pola_rahasia = re.compile(r"(AIza[0-9A-Za-z_-]{20,}|sk-ant-[0-9A-Za-z_-]{10,}|sk-[0-9A-Za-z]{20,}|ghp_[0-9A-Za-z]{20,})")
for p in ROOT.rglob("*"):
    if p.is_file() and ".git" not in p.parts and p.suffix in {".js", ".html", ".php", ".py", ".json", ".md", ".txt", ".csv"} and p.stat().st_size < 3_000_000:
        if p.name == "cek.py": continue
        if pola_rahasia.search(p.read_text(encoding="utf-8", errors="ignore")): salah.append(f"kemungkinan API key/token di {p.relative_to(ROOT)}")
if (ROOT / "secrets" / "config.php").exists(): peringatan.append("secrets/config.php ada di folder repo: pastikan tidak ikut di-commit (.gitignore memblokirnya)")

for x in peringatan[:40]: print("PERINGATAN:", x)
if len(peringatan) > 40: print(f"... dan {len(peringatan) - 40} peringatan lain")
for x in salah: print("KESALAHAN:", x)
print("SELESAI:", "ADA KESALAHAN" if salah else "tidak ada kesalahan", f"({len(peringatan)} peringatan)")
sys.exit(1 if salah else 0)
