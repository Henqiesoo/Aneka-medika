#!/usr/bin/env python3
"""Membuat sql/aneka_medica.sql (struktur + semua barang) dari sql/skema.sql dan data/produk.json.

Pemakaian (dari folder repo):
  python3 tools/buat_sql.py
  python3 tools/buat_sql.py --gudang data/gudang.lokal.json --keluar /lokasi/lain/aneka_medica.sql

File hasilnya diimpor sekali lewat phpMyAdmin Hostinger. Isinya MENGHAPUS tabel lama,
jadi jangan impor ulang setelah toko berjalan (pesanan ikut hilang).
Berat diambil dari data/berat.csv (data owner); barang yang tidak ada di sana tetap kosong (NULL).
Alamat gudang tidak disimpan di repo (repo publik): berikan lewat --gudang, file JSON berisi
kunci tabel pengaturan, mis. {"gudang_alamat": "...", "gudang_kota": "..."}.
"""
import argparse
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SKEMA = ROOT / "sql" / "skema.sql"
DATA = ROOT / "data" / "produk.json"
KELUAR = ROOT / "sql" / "aneka_medica.sql"
BERAT = ROOT / "data" / "berat.csv"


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


def baca_berat():
    produk, varian = {}, {}
    if BERAT.exists():
        with BERAT.open(encoding="utf-8") as fh:
            for r in csv.DictReader(fh):
                if not (r.get("kode") or "").strip().isdigit() or not (r.get("berat_gram") or "").strip():
                    continue
                kode, berat = int(r["kode"]), int(r["berat_gram"])
                if (r.get("varian") or "").strip():
                    varian[(kode, r["varian"].strip())] = berat
                else:
                    produk[kode] = berat
    return produk, varian


def main():
    arg = argparse.ArgumentParser()
    arg.add_argument("--gudang", type=Path)
    arg.add_argument("--keluar", type=Path, default=KELUAR)
    arg = arg.parse_args()
    berat_p, berat_v = baca_berat()
    d = json.loads(DATA.read_text(encoding="utf-8"))
    produk = d["produk"]
    keluar = [SKEMA.read_text(encoding="utf-8").replace("SET FOREIGN_KEY_CHECKS = 1;", "").rstrip(), ""]
    keluar.append(f"-- {len(produk)} barang dari data/produk.json (data Shopee diambil {d.get('dibuat', '')})")
    kolom = ("id, nama, kategori, harga, harga_maks, harga_coret, diskon, habis, aktif, berat_gram, foto, tier, deskripsi, spek, "
             "terjual, terjual_plus, rating, jumlah_ulasan, ulasan, sumber, diambil, ig, fb, yt, izin_edar, grosir")
    for p in produk:
        nilai = [p["kode"], p["nama"], p.get("kategori") or "Lainnya", p.get("harga") or 0, p.get("hargaMaks") or 0,
                 p.get("coret") or 0, p.get("diskon") or "", bool(p.get("habis")), not p.get("arsip"), berat_p.get(p["kode"]),
                 j(p.get("foto") or []), j(p.get("tier") or []), p.get("deskripsi") or "", j(p.get("spek") or {}),
                 p.get("terjual") or 0, bool(p.get("terjualPlus")), p.get("rating") or 0, p.get("jumlahUlasan") or 0,
                 j(p.get("ulasan") or []), p.get("sumber") or "", p.get("diambil") or None,
                 p.get("ig") or "", p.get("fb") or "", p.get("yt") or "",
                 p.get("izin") or "", j(p["grosir"]) if p.get("grosir") else None]
        teks = ", ".join(s(x) for x in nilai)
        keluar.append(f"INSERT INTO produk ({kolom}) VALUES ({teks});")
    for p in produk:
        baris = []
        for i, v in enumerate(p.get("varian") or []):
            baris.append("(" + ", ".join([s(p["kode"]), s(i), s(v["nama"]), s(v.get("harga")), s(v.get("coret")),
                                          s(v.get("stok")), s(bool(v.get("habis"))), s(v.get("foto") or ""),
                                          s(berat_v.get((p["kode"], v["nama"]))), s(bool(v.get("arsip")))]) + ")")
        if baris:
            keluar.append("INSERT INTO produk_varian (produk_id, urutan, nama, harga, harga_coret, stok, habis, foto, berat_gram, arsip) VALUES\n  "
                          + ",\n  ".join(baris) + ";")
    if arg.gudang:
        for kunci, nilai in json.loads(arg.gudang.read_text(encoding="utf-8")).items():
            if kunci.startswith("gudang_") or kunci == "berat_kemasan_gram":
                keluar.append(f"UPDATE pengaturan SET nilai = {s(str(nilai))} WHERE kunci = {s(kunci)};")
    keluar.append("\nSET FOREIGN_KEY_CHECKS = 1;\n")
    arg.keluar.write_text("\n".join(keluar), encoding="utf-8")
    ada_berat = sum(1 for p in produk if p["kode"] in berat_p)
    print(f"{arg.keluar}: {len(produk)} barang ({ada_berat} dengan berat), {sum(len(p.get('varian') or []) for p in produk)} varian"
          + (", alamat gudang ikut" if arg.gudang else ""))


if __name__ == "__main__":
    main()
