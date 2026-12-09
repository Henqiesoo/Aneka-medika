#!/usr/bin/env python3
"""Opsional: unduh foto utama dari CDN Shopee ke catalog/ dalam WebP kecil (lebar maks 640 px).
Jalankan di komputer yang bisa membuka Shopee:   python3 tools/unduh_foto.py
Perlu:  pip install pillow
Setelah selesai jalankan:  python3 tools/bangun_data.py   (foto yang sudah ada di catalog/ otomatis dipakai).
Tanpa langkah ini situs tetap jalan: foto dimuat langsung dari CDN Shopee."""
import io, json, sys, urllib.request
from pathlib import Path
try:
    from PIL import Image
except ImportError:
    sys.exit("Pasang Pillow dulu: pip install pillow")
ROOT = Path(__file__).resolve().parent.parent
CDN = "https://down-id.img.susercontent.com/file/"
d = json.loads((ROOT / "data" / "produk.json").read_text(encoding="utf-8"))
(ROOT / "catalog").mkdir(exist_ok=True)
n = 0
for p in d["produk"]:
    for f in p["foto"][:1]:
        if not f.startswith("s:"): continue
        h = f[2:]
        out = ROOT / "catalog" / f"{p['kode']}-{h[:8]}.webp"
        if out.exists(): continue
        try:
            raw = urllib.request.urlopen(urllib.request.Request(CDN + h, headers={"User-Agent": "Mozilla/5.0"}), timeout=20).read()
            im = Image.open(io.BytesIO(raw)).convert("RGB")
            im.thumbnail((640, 640))
            im.save(out, "WEBP", quality=72, method=6)
            n += 1
        except Exception as e:
            print("gagal", p["kode"], e)
print("selesai,", n, "foto baru")
