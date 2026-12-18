#!/usr/bin/env python3
"""Membuat sql/aneka_medica.sql (struktur + semua barang) dari sql/skema.sql dan data/produk.json.

Pemakaian (dari folder repo):  python3 tools/buat_sql.py
File hasilnya diimpor sekali lewat phpMyAdmin Hostinger. Isinya MENGHAPUS tabel lama,
jadi jangan impor ulang setelah toko berjalan (pesanan ikut hilang).
Berat dan ukuran barang sengaja dibiarkan kosong (NULL): diisi dari data owner, bukan ditebak.
"""
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SKEMA = ROOT / "sql" / "skema.sql"
DATA = ROOT / "data" / "produk.json"
KELUAR = ROOT / "sql" / "aneka_medica.sql"


class Mentah(str):
    pass


def s(nilai):
    if isinstance(nilai, Mentah):
        return nilai
    if nilai is None:
        return "NULL"
    if isinstance(nilai, bool):
        return "1" if nilai else "0"
    if isinstance(nilai, (int, float)):
        return str(nilai)
    t = str(nilai)
    for a, b in (("\\", "\\\\"), ("'", "\\'"), ("\0", "\\0"), ("\n", "\\n"), ("\r", "\\r"), ("\x1a", "\\Z")):
        t = t.replace(a, b)
    return "'" + t + "'"


def j(obj):
    return Mentah(s(json.dumps(obj, ensure_ascii=False, separators=(",", ":"))))


def main():
    d = json.loads(DATA.read_text(encoding="utf-8"))
    produk = d["produk"]
    keluar = [SKEMA.read_text(encoding="utf-8").replace("SET FOREIGN_KEY_CHECKS = 1;", "").rstrip(), ""]
    keluar.append(f"-- {len(produk)} barang dari data/produk.json (data Shopee diambil {d.get('dibuat', '')})")
    kolom = ("id, nama, kategori, harga, harga_maks, harga_coret, diskon, habis, aktif, foto, tier, deskripsi, spek, "
             "terjual, terjual_plus, rating, jumlah_ulasan, ulasan, sumber, diambil, ig, fb, yt")
    for p in produk:
        nilai = [p["kode"], p["nama"], p.get("kategori") or "Lainnya", p.get("harga") or 0, p.get("hargaMaks") or 0,
                 p.get("coret") or 0, p.get("diskon") or "", bool(p.get("habis")), True,
                 j(p.get("foto") or []), j(p.get("tier") or []), p.get("deskripsi") or "", j(p.get("spek") or {}),
                 p.get("terjual") or 0, bool(p.get("terjualPlus")), p.get("rating") or 0, p.get("jumlahUlasan") or 0,
                 j(p.get("ulasan") or []), p.get("sumber") or "", p.get("diambil") or None,
                 p.get("ig") or "", p.get("fb") or "", p.get("yt") or ""]
        teks = ", ".join(s(x) for x in nilai)
        keluar.append(f"INSERT INTO produk ({kolom}) VALUES ({teks});")
    for p in produk:
        baris = []
        for i, v in enumerate(p.get("varian") or []):
            baris.append("(" + ", ".join([s(p["kode"]), s(i), s(v["nama"]), s(v.get("harga")), s(v.get("coret")),
                                          s(v.get("stok")), s(bool(v.get("habis"))), s(v.get("foto") or "")]) + ")")
        if baris:
            keluar.append("INSERT INTO produk_varian (produk_id, urutan, nama, harga, harga_coret, stok, habis, foto) VALUES\n  "
                          + ",\n  ".join(baris) + ";")
    keluar.append("\nSET FOREIGN_KEY_CHECKS = 1;\n")
    KELUAR.write_text("\n".join(keluar), encoding="utf-8")
    print(f"{KELUAR.relative_to(ROOT)}: {len(produk)} barang, {sum(len(p.get('varian') or []) for p in produk)} varian")


if __name__ == "__main__":
    main()
