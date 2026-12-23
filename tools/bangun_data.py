#!/usr/bin/env python3
"""Membangun data/produk.json (dibaca situs) dari tiga sumber:

  1. aneka-medica-210.json   ekspor toko Shopee (sumber utama harga, varian, terjual, rating, ulasan)
  2. produk.csv              daftar lama (HANYA barang yang tidak ada di ekspor Shopee yang dipakai apa adanya;
                             barang yang sudah cocok dipakai fotonya/varian-warnanya)
  3. data/tambahan.csv       isian manual Ko: link video IG/FB/YT, ganti nama, sembunyikan barang, dst.
  4. data/varian_rapi.csv    rapikan varian: label pilihan (tier), nama dan urutan varian ("lama=baru|lama=baru").

Pemakaian (dari folder repo):   python3 tools/bangun_data.py
Hanya memakai pustaka standar Python. Tidak menghapus apa pun; hanya menulis data/produk.json
dan menambah baris baru di data/kode_produk.json bila ada barang Shopee baru.

Aturan data: yang kosong tetap kosong (tidak diisi / dikarang).
"""
import csv, json, re, sys, datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SHOPEE = ROOT / "aneka-medica-210.json"
LAMA = ROOT / "produk.csv"
TAMBAHAN = ROOT / "data" / "tambahan.csv"
PADANAN = ROOT / "data" / "padanan_lama.json"
KODE = ROOT / "data" / "kode_produk.json"
KELUAR = ROOT / "data" / "produk.json"
BERAT = ROOT / "data" / "berat.csv"
FOTO_VARIAN = ROOT / "data" / "foto_varian.csv"
VARIAN_RAPI = ROOT / "data" / "varian_rapi.csv"
FOTO_SEMBUNYI = ROOT / "data" / "foto_sembunyi.csv"
FOTO_TAMBAHAN = ROOT / "data" / "foto_tambahan.csv"
GROSIR = ROOT / "data" / "grosir.csv"
IZIN = ROOT / "data" / "izin_edar.csv"

KATEGORI = ["Stetoskop", "Alat ukur", "Lab & reagen", "Alat bantu", "P3K & luka", "Lainnya"]
MAKS_HARGA = 50_000_000  # angka di atas ini dianggap salah baca (mis. "Rp710.000.740.000")


def rp_semua(teks):
    """Semua angka rupiah wajar dalam satu teks, mis. 'Rp1.400.000 - Rp1.600.000' -> [1400000, 1600000]."""
    out = []
    for m in re.findall(r"Rp\s?([\d.]+)", teks or ""):
        n = int(m.replace(".", ""))
        if 0 < n <= MAKS_HARGA:
            out.append(n)
    return out


def angka_terjual(teks):
    t = str(teks or "").strip()
    m = re.match(r"^(\d+(?:[.,]\d+)?)\s*(RB)?\s*(\+)?$", t, re.I)
    if not m:
        return 0, False
    n = float(m.group(1).replace(",", "."))
    if m.group(2):
        n *= 1000
    return int(round(n)), bool(m.group(3))


def hash_foto(url):
    m = re.search(r"/file/([A-Za-z0-9_.-]+)$", url or "")
    return m.group(1) if m else ""


def bersih_deskripsi(teks):
    """Buang baris berisi tautan atau nomor telepon lain, rapikan baris kosong."""
    pola = re.compile(r"(https?://|www\.|wa\.me|\b0?8\d{8,12}\b|\+?62\d{8,12})", re.I)
    baris = [b.rstrip() for b in (teks or "").replace("\r", "").split("\n")]
    baris = [b for b in baris if not pola.search(b)]
    hasil = "\n".join(baris)
    hasil = re.sub(r"\n{3,}", "\n\n", hasil).strip()
    return hasil[:2500]


def baca_spesifikasi(teks):
    """Ambil Merek, Asal Produk, Dikirim Dari (bila bukan '-')."""
    baris = [b.strip() for b in (teks or "").split("\n") if b.strip()]
    hasil = {}
    kunci = {"Merek": "merek", "Asal Produk": "asal", "Dikirim Dari": "dari"}
    for i, b in enumerate(baris[:-1]):
        if b in kunci and baris[i + 1] not in kunci and baris[i + 1] != "-":
            hasil[kunci[b]] = baris[i + 1].title() if b == "Dikirim Dari" else baris[i + 1]
    return hasil


def kategori_web(p):
    nama = (p["nama"] or "").lower()
    jalur = " > ".join(p.get("kategori") or []).lower()
    def ada(*kata):
        return any(k in nama for k in kata)
    if "stetoskop" in jalur or ada("stetoskop", "stethoscope", "eartip", "ear tip", "membran stetoskop", "littmann"):
        return "Stetoskop"
    if "p3k" in jalur or ada("plester", "perban", "kasa ", "dermafix", "hypafix", "tensoplast", "betadine"):
        return "P3K & luka"
    if "alat bantu" in jalur or ada("kasur", "decubitus", "tongkat", "kursi roda", "walker", "korset", "oppo",
                                    "deker", "support", "bantal", "wing ring", "hearing aid", "alat bantu dengar",
                                    "kruk", "stocking", "lumbar", "collar", "nebulizer"):
        return "Alat bantu"
    if ada("tensi", "oxymeter", "oximeter", "thermometer", "termometer", "timbangan", "glucose", "gula darah",
           "asam urat", "kolesterol", "alcohol tester", "alkohol tester", "tensimeter", "stetho") \
            or "tekanan darah" in jalur or "alat tes & monitor" in jalur:
        # rapid test dan reagen tetap di Lab & reagen
        if not ada("rapid test", "monotes", "orient gene", "device", "strip", "reagent", "solution"):
            return "Alat ukur"
    if ada("hanna", "reagen", "reagent", "solution", "buffer", "calibration", "colorimeter", "ph meter", "tds",
           "rapid test", "monotes", "orient gene", "device", "strip", "cassette", "casette", "test kit",
           "laboratorium", "orp", "conductivity", "checker") or "laboratorium" in jalur:
        return "Lab & reagen"
    if "alat tes & monitor" in jalur:
        return "Alat ukur"
    return "Lainnya"


def baca_csv(path):
    if not path.exists():
        return []
    with open(path, encoding="utf-8-sig", newline="") as f:
        return list(csv.DictReader(f))


# Merek monotes sudah berganti nama jadi Orient Gene (pemilik, 19 Des 2026).
# Berlaku untuk barang yang namanya sudah memuat "Orient Gene": deskripsi, merek, dan varian lama.
# Ulasan pembeli tidak diubah (itu kata-kata pembeli).
_OG = "Orient Gene"
_ATURAN_OG = [
    (re.compile(r"^[^\n]*catatan monotes[^\n]*ganti merk[^\n]*\n?", re.I | re.M), ""),
    (re.compile(r"\bmono\s?tes\s*/\s*orient(?:\s?gene)?\b", re.I), _OG),
    (re.compile(r"\borient\s?gene\s*/\s*mono\s?tes\b", re.I), _OG),
    (re.compile(r"#mono\s?tes", re.I), "#orientgene"),
    (re.compile(r"\bmono\s?tes\b", re.I), _OG),
    (re.compile(r"\bOrient Gene(?:\s*/\s*Orient Gene)+\b"), _OG),
]


def ganti_monotes(it):
    if not re.search(r"orient\s?gene", it.get("nama", ""), re.I):
        return
    d = it.get("deskripsi") or ""
    for pola, ganti in _ATURAN_OG:
        d = pola.sub(ganti, d)
    it["deskripsi"] = d.strip()
    it["spek"] = dict(it.get("spek") or {})
    it["spek"]["merek"] = _OG
    for v in it.get("varian") or []:
        if re.search(r"\bmono(?:\s?tes)?\b", v["nama"], re.I):
            v["arsip"] = True  # varian merek lama (sudah habis): disimpan, tidak tampil


def main():
    sh = json.loads(SHOPEE.read_text(encoding="utf-8"))
    diambil = (sh.get("diambil_pada") or "")[:10]
    lama = baca_csv(LAMA)
    tambahan = {str(r.get("kode", "")).strip(): r for r in baca_csv(TAMBAHAN) if str(r.get("kode", "")).strip()}
    padanan = json.loads(PADANAN.read_text(encoding="utf-8")) if PADANAN.exists() else {}
    kode_peta = json.loads(KODE.read_text(encoding="utf-8")) if KODE.exists() else {}
    shopee_ke_lama = {v: int(k) for k, v in padanan.items()}
    lama_per_no = {int(r["no"]): r for r in lama if str(r.get("no", "")).strip().isdigit()}

    # kode: barang lama pakai nomor lamanya; barang Shopee baru dapat nomor lanjutan yang tetap (disimpan)
    pakai = set(lama_per_no) | {int(v) for v in kode_peta.values()}
    berikut = max(pakai | {0}) + 1
    for p in sh["produk"]:
        if p["id"] in shopee_ke_lama:
            kode_peta[p["id"]] = shopee_ke_lama[p["id"]]
        elif p["id"] not in kode_peta:
            kode_peta[p["id"]] = berikut
            berikut += 1
    KODE.write_text(json.dumps(kode_peta, indent=1, sort_keys=True), encoding="utf-8")

    hasil = []
    for p in sh["produk"]:
        kode = int(kode_peta[p["id"]])
        asal_lama = lama_per_no.get(shopee_ke_lama.get(p["id"], -1))
        harga_p = rp_semua(p["harga"])
        varian = []
        lama_varian = {}
        if asal_lama and asal_lama.get("varian"):
            for s in asal_lama["varian"].split("|"):
                bag = s.split("=")
                if len(bag) >= 3 and re.match(r"^[\w.-]+$", bag[2].strip()):
                    lama_varian[bag[0].strip().lower()] = "catalog/" + bag[2].strip()
        for v in p.get("varian") or []:
            hv = rp_semua(v.get("harga"))
            item = {"nama": v["varian"], "habis": bool(v.get("habis"))}
            if hv:
                item["harga"] = hv[0]
            hc = rp_semua(v.get("harga_coret"))
            if hc:
                item["coret"] = hc[0]
            if isinstance(v.get("stok"), int) and v["stok"] > 0:
                item["stok"] = v["stok"]
            ft = lama_varian.get(v["varian"].strip().lower())
            if ft:
                item["foto"] = ft
            varian.append(item)
        tersedia = [v["harga"] for v in varian if not v["habis"] and "harga" in v]
        semua_v = [v["harga"] for v in varian if "harga" in v]
        daftar_harga = tersedia or semua_v or harga_p
        if not daftar_harga:
            print("LEWAT (tanpa harga):", p["nama"], file=sys.stderr)
            continue
        harga_min, harga_maks = min(daftar_harga), max(daftar_harga)
        coret = rp_semua(p.get("harga_coret"))
        stok_total = p.get("stok_total")
        habis = (stok_total == 0) or (bool(varian) and all(v["habis"] for v in varian))

        fotos = [hash_foto(u) for u in (p.get("foto") or [])]
        fotos = ["s:" + h for h in fotos if h]
        # bila foto sudah diunduh ke catalog/ oleh tools/unduh_foto.py, pakai berkas lokal itu
        fotos = [("catalog/%d-%s.webp" % (kode, f[2:10]) if (ROOT / "catalog" / ("%d-%s.webp" % (kode, f[2:10]))).exists() else f) for f in fotos]
        if asal_lama and (asal_lama.get("foto") or "").strip():
            lokal = "catalog/" + asal_lama["foto"].strip()
            fotos = [lokal] + fotos[1:]

        terjual, plus = angka_terjual(p.get("terjual_tampil"))
        ulasan = []
        for u in (p.get("ulasan_teratas") or [])[:3]:
            teks = (u.get("teks") or "").strip()
            if not teks:
                continue
            nama_u = u.get("user") or ""
            ulasan.append({
                "nama": nama_u if "*" in nama_u else "",
                "tanggal": (u.get("tanggal") or "")[:10],
                "bintang": int(u.get("bintang") or 0),
                "teks": teks[:600],
            })
        item = {
            "kode": kode,
            "nama": p["nama"].strip(),
            "kategori": (asal_lama or {}).get("kategori") if asal_lama and (asal_lama.get("kategori") in KATEGORI) else kategori_web(p),
            "harga": harga_min,
            "hargaMaks": harga_maks if harga_maks != harga_min else 0,
            "coret": min(coret) if coret else 0,
            "diskon": (p.get("diskon") or "").replace("-", "").strip() if coret else "",
            "habis": habis,
            "foto": fotos,
            "varian": varian,
            "tier": [t["nama"] for t in (p.get("tier_varian") or [])],
            "deskripsi": bersih_deskripsi(p.get("deskripsi")),
            "spek": baca_spesifikasi(p.get("spesifikasi")),
            "terjual": terjual,
            "terjualPlus": plus,
            "rating": float(p["rating"]) if p.get("rating") else 0,
            "jumlahUlasan": int(p["jumlah_ulasan"]) if p.get("jumlah_ulasan") else 0,
            "ulasan": ulasan,
            "sumber": "shopee",
            "diambil": diambil,
        }
        hasil.append(item)

    # barang lama yang tidak ada di ekspor Shopee: dibiarkan (dipakai apa adanya)
    sudah = set(shopee_ke_lama.values())
    lama_saja = 0
    for no, r in sorted(lama_per_no.items()):
        if no in sudah:
            continue
        try:
            harga = int(re.sub(r"\D", "", r["harga"]))
        except ValueError:
            continue
        if harga <= 0:
            continue
        varian = []
        for s in (r.get("varian") or "").split("|"):
            bag = [b.strip() for b in s.split("=")]
            if bag and bag[0]:
                v = {"nama": bag[0], "habis": False}
                if len(bag) > 1 and re.sub(r"\D", "", bag[1]):
                    v["harga"] = int(re.sub(r"\D", "", bag[1]))
                if len(bag) > 2 and re.match(r"^[\w.-]+$", bag[2]):
                    v["foto"] = "catalog/" + bag[2]
                varian.append(v)
        terj, plus = angka_terjual(r.get("terjual"))
        try:
            rating = float((r.get("rating") or "").replace(",", "."))
        except ValueError:
            rating = 0
        hasil.append({
            "kode": no, "nama": r["nama"].strip(),
            "kategori": r["kategori"] if r["kategori"] in KATEGORI else "Lainnya",
            "harga": harga, "hargaMaks": 0, "coret": 0, "diskon": "", "habis": False,
            "foto": (["catalog/" + r["foto"].strip()] if (r.get("foto") or "").strip() else []),
            "varian": varian, "tier": [], "deskripsi": "", "spek": {},
            "terjual": terj, "terjualPlus": plus, "rating": rating if 0 < rating <= 5 else 0,
            "jumlahUlasan": 0, "ulasan": [], "sumber": "lama", "diambil": "",
            "ig": (r.get("ig") or "").strip(), "fb": (r.get("fb") or "").strip(),
        })
        lama_saja += 1

    # isian manual (data/tambahan.csv): link video, ganti nama, sembunyikan
    ada_berat = {int(r["kode"]) for r in baca_csv(BERAT) if str(r.get("kode", "")).strip().isdigit()
                 and str(r.get("berat_gram", "")).strip()}
    # foto varian dari Tokopedia toko atau foto toko di catalog/, hanya untuk varian yang belum punya foto
    foto_varian = {}
    for r in baca_csv(FOTO_VARIAN):
        f = str(r.get("foto", "")).strip()
        ok = re.fullmatch(r"t:[A-Za-z0-9/_.~-]+", f) or (re.fullmatch(r"catalog/[A-Za-z0-9_.-]+", f) and (ROOT / f).exists())
        if str(r.get("kode", "")).strip().isdigit() and ok:
            foto_varian[(int(r["kode"]), str(r.get("varian", "")).strip().lower())] = f
    for it in hasil:
        for v in it.get("varian") or []:
            f = foto_varian.get((it["kode"], v["nama"].strip().lower()))
            if f and not v.get("foto"):
                v["foto"] = f
    # rapikan varian (data/varian_rapi.csv): label pilihan, nama dan urutan; varian yang tidak disebut tetap di belakang
    for r in baca_csv(VARIAN_RAPI):
        if not str(r.get("kode", "")).strip().isdigit():
            continue
        it = next((x for x in hasil if x["kode"] == int(r["kode"])), None)
        if not it:
            continue
        if (r.get("tier") or "").strip():
            it["tier"] = [(r.get("tier") or "").strip()]
        urut = []
        for pasang in (r.get("varian") or "").split("|"):
            if "=" not in pasang:
                continue
            lama, baru = (x.strip() for x in pasang.split("=", 1))
            v = next((v for v in it.get("varian") or [] if v["nama"].strip().lower() == lama.lower()), None)
            if v and v not in urut:
                v["nama"] = baru
                urut.append(v)
        if urut:
            it["varian"] = urut + [v for v in it["varian"] if v not in urut]
    # foto tambahan dari Tokopedia toko (data/foto_tambahan.csv), dipasang di depan
    tambah_foto = {}
    for r in baca_csv(FOTO_TAMBAHAN):
        f = str(r.get("foto", "")).strip()
        if str(r.get("kode", "")).strip().isdigit() and re.fullmatch(r"t:[A-Za-z0-9/_.~-]+", f):
            tambah_foto.setdefault(int(r["kode"]), []).append(f)
    for it in hasil:
        baru = [f for f in tambah_foto.get(it["kode"], []) if f not in (it.get("foto") or [])]
        if baru:
            it["foto"] = baru + list(it.get("foto") or [])
    # foto yang disembunyikan (data/foto_sembunyi.csv), mis. kotak merek lama; tetap tercatat di file itu
    sembunyi = {}
    for r in baca_csv(FOTO_SEMBUNYI):
        if str(r.get("kode", "")).strip().isdigit():
            sembunyi.setdefault(int(r["kode"]), set()).add(str(r.get("foto", "")).strip())
    for it in hasil:
        buang = sembunyi.get(it["kode"])
        if buang:
            sisa = [f for f in it.get("foto") or [] if f not in buang]
            if sisa:  # jangan sampai barang tanpa foto
                it["foto"] = sisa
    # harga grosir (data/grosir.csv) dan nomor izin edar (data/izin_edar.csv)
    grosir = {}
    for r in baca_csv(GROSIR):
        if all(str(r.get(k, "")).strip().isdigit() for k in ("kode", "min", "harga")):
            grosir.setdefault(int(r["kode"]), []).append({"min": int(r["min"]), "harga": int(r["harga"])})
    izin = {int(r["kode"]): r["nomor"].strip() for r in baca_csv(IZIN) if str(r.get("kode", "")).strip().isdigit() and (r.get("nomor") or "").strip()}
    for it in hasil:
        if it["kode"] in grosir and not it.get("varian"):
            it["grosir"] = sorted(grosir[it["kode"]], key=lambda g: g["min"])
        if it["kode"] in izin:
            it["izin"] = izin[it["kode"]]
    keluar = []
    for it in hasil:
        t = tambahan.get(str(it["kode"]), {})
        if (t.get("nama") or "").strip():
            it["nama"] = t["nama"].strip()
        for k in ("ig", "fb", "yt"):
            v = (t.get(k) or "").strip()
            if v:
                it[k] = v
        tampil = (t.get("tampil") or "ya").strip().lower()
        if tampil == "tidak":
            continue
        if tampil == "arsip":
            it["arsip"] = True  # disimpan, tidak tampil di etalase dan chat; bisa ditampilkan lagi lewat admin
        ganti_monotes(it)
        # barang tanpa berat diarsipkan: tetap di data, tidak tampil di etalase dan chat
        if it["kode"] not in ada_berat:
            it["arsip"] = True
        keluar.append(it)

    keluar.sort(key=lambda x: x["kode"])
    data = {
        "dibuat": datetime.date.today().isoformat(),
        "sumberShopee": {"url": sh.get("url_toko", ""), "diambil": diambil},
        "produk": keluar,
    }
    KELUAR.write_text(json.dumps(data, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    kat = {}
    for it in keluar:
        kat[it["kategori"]] = kat.get(it["kategori"], 0) + 1
    print(f"arsip (tanpa berat atau ditandai arsip): {sum(1 for it in keluar if it.get('arsip'))} barang")
    print(f"data/produk.json: {len(keluar)} barang ({len(keluar) - lama_saja} dari Shopee, {lama_saja} barang lama dibiarkan)")
    print("kategori:", kat)


if __name__ == "__main__":
    main()
