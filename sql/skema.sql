-- Struktur database toko Aneka Medica (MySQL 8 / MariaDB 10.6+, utf8mb4).
-- Database dibuat dulu di hPanel Hostinger, lalu file aneka_medica.sql (struktur + data) diimpor lewat phpMyAdmin.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS pesanan_item;
DROP TABLE IF EXISTS pesanan;
DROP TABLE IF EXISTS produk_varian;
DROP TABLE IF EXISTS produk;
DROP TABLE IF EXISTS pengaturan;
DROP TABLE IF EXISTS nomor_urut;
DROP TABLE IF EXISTS batas_akses;
DROP TABLE IF EXISTS ongkir_kutip;

CREATE TABLE produk (
  id             INT UNSIGNED NOT NULL,              -- sama dengan "Kode" yang tampil di situs
  nama           VARCHAR(255) NOT NULL,
  kategori       VARCHAR(40)  NOT NULL DEFAULT 'Lainnya',
  harga          INT UNSIGNED NOT NULL DEFAULT 0,
  harga_maks     INT UNSIGNED NOT NULL DEFAULT 0,
  harga_coret    INT UNSIGNED NOT NULL DEFAULT 0,
  diskon         VARCHAR(10)  NOT NULL DEFAULT '',
  grosir         TEXT         NULL,                   -- JSON: [{"min":1000,"harga":3400}, ...]; barang tanpa varian saja
  habis          TINYINT(1)   NOT NULL DEFAULT 0,
  aktif          TINYINT(1)   NOT NULL DEFAULT 1,     -- 0 = disembunyikan dari etalase
  berat_gram     INT UNSIGNED NULL,                   -- berat kirim (sudah dengan kemasan); NULL = belum diisi
  panjang_cm     DECIMAL(6,1) NULL,
  lebar_cm       DECIMAL(6,1) NULL,
  tinggi_cm      DECIMAL(6,1) NULL,
  izin_edar      VARCHAR(60)  NOT NULL DEFAULT '',
  foto           TEXT         NULL,                   -- JSON: ["catalog/...", "s:<kode foto Shopee>"]
  tier           TEXT         NULL,                   -- JSON: nama pilihan varian, mis. ["Warna"]
  deskripsi      MEDIUMTEXT   NULL,
  spek           TEXT         NULL,                   -- JSON: {"merek":..., "asal":..., "dari":...}
  terjual        INT UNSIGNED NOT NULL DEFAULT 0,     -- angka asli dari Shopee, jangan dikarang
  terjual_plus   TINYINT(1)   NOT NULL DEFAULT 0,
  rating         DECIMAL(2,1) NOT NULL DEFAULT 0,
  jumlah_ulasan  INT UNSIGNED NOT NULL DEFAULT 0,
  ulasan         MEDIUMTEXT   NULL,                   -- JSON: ulasan pilihan dari Shopee
  sumber         VARCHAR(20)  NOT NULL DEFAULT '',
  diambil        DATE         NULL,                   -- tanggal data diambil dari Shopee
  ig             VARCHAR(255) NOT NULL DEFAULT '',
  fb             VARCHAR(255) NOT NULL DEFAULT '',
  yt             VARCHAR(255) NOT NULL DEFAULT '',
  diubah         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_kategori (kategori, aktif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE produk_varian (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  produk_id      INT UNSIGNED NOT NULL,
  urutan         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  nama           VARCHAR(150) NOT NULL,
  harga          INT UNSIGNED NULL,                   -- NULL = ikut harga produk
  harga_coret    INT UNSIGNED NULL,
  stok           INT UNSIGNED NULL,
  habis          TINYINT(1)   NOT NULL DEFAULT 0,
  foto           VARCHAR(255) NOT NULL DEFAULT '',
  berat_gram     INT UNSIGNED NULL,                   -- NULL = ikut berat produk
  arsip          TINYINT(1)   NOT NULL DEFAULT 0,     -- 1 = disimpan tapi tidak tampil (mis. merek lama)
  PRIMARY KEY (id),
  UNIQUE KEY uq_produk_nama (produk_id, nama),
  CONSTRAINT fk_varian_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pesanan (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode             VARCHAR(20)  NOT NULL,             -- AM-yymmdd-0001
  status           ENUM('baru','menunggu_bayar','dibayar','dikemas','dikirim','selesai','batal') NOT NULL DEFAULT 'baru',
  nama_penerima    VARCHAR(120) NOT NULL,
  telepon          VARCHAR(20)  NOT NULL,
  alamat           TEXT         NOT NULL,
  kecamatan        VARCHAR(100) NOT NULL,
  kota             VARCHAR(100) NOT NULL,
  kode_pos         CHAR(5)      NOT NULL,
  kurir            VARCHAR(40)  NOT NULL,
  kurir_kode       VARCHAR(30)  NOT NULL DEFAULT '',  -- kode Biteship, mis. jne; kosong bila ongkir manual
  layanan_kode     VARCHAR(30)  NOT NULL DEFAULT '',  -- kode layanan Biteship, mis. reg
  catatan          TEXT         NULL,
  perlu_invoice    TINYINT(1)   NOT NULL DEFAULT 0,
  nama_invoice     VARCHAR(150) NOT NULL DEFAULT '',
  kode_voucher     VARCHAR(40)  NOT NULL DEFAULT '',  -- dicek penjual; potongan diisi admin
  subtotal         INT UNSIGNED NOT NULL,             -- dihitung server dari harga di database
  potongan         INT UNSIGNED NOT NULL DEFAULT 0,
  ongkir           INT UNSIGNED NULL,
  total_berat_gram INT UNSIGNED NULL,                 -- NULL bila ada barang yang beratnya belum diisi
  resi             VARCHAR(60)  NOT NULL DEFAULT '',
  biteship_id      VARCHAR(60)  NOT NULL DEFAULT '',  -- id order Biteship setelah pickup diminta
  catatan_admin    TEXT         NULL,
  ip_hash          CHAR(64)     NOT NULL DEFAULT '',
  dibuat           DATETIME     NOT NULL,
  diubah           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kode (kode),
  KEY idx_status (status, dibuat)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pesanan_item (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pesanan_id   INT UNSIGNED NOT NULL,
  produk_id    INT UNSIGNED NOT NULL,
  nama_produk  VARCHAR(255) NOT NULL,                 -- disalin saat pesan, supaya riwayat tidak berubah
  varian       VARCHAR(150) NOT NULL DEFAULT '',
  harga        INT UNSIGNED NOT NULL,
  qty          SMALLINT UNSIGNED NOT NULL,
  berat_gram   INT UNSIGNED NULL,                     -- per buah
  PRIMARY KEY (id),
  KEY idx_pesanan (pesanan_id),
  CONSTRAINT fk_item_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pengaturan (
  kunci  VARCHAR(60) NOT NULL,
  nilai  TEXT        NULL,
  PRIMARY KEY (kunci)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nomor pesanan berurutan per hari: AM-yymmdd-0001, -0002, ...
CREATE TABLE nomor_urut (
  tanggal   DATE         NOT NULL,
  terakhir  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pencatat percobaan untuk membatasi kiriman pesanan dan login admin
CREATE TABLE batas_akses (
  kunci  VARCHAR(80)  NOT NULL,
  waktu  INT UNSIGNED NOT NULL,
  KEY idx_kunci (kunci, waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ongkir yang sudah dihitung Biteship untuk pembeli; dicek ulang saat pesanan dicatat
CREATE TABLE ongkir_kutip (
  id             CHAR(32)     NOT NULL,
  kode_pos       CHAR(5)      NOT NULL,
  berat_gram     INT UNSIGNED NOT NULL,
  kurir_kode     VARCHAR(30)  NOT NULL,
  layanan_kode   VARCHAR(30)  NOT NULL,
  label          VARCHAR(120) NOT NULL,
  harga          INT UNSIGNED NOT NULL,
  waktu          INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_waktu (waktu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alamat gudang/pengirim: diisi lewat admin (menu Pengaturan) setelah data dari owner masuk.
INSERT INTO pengaturan (kunci, nilai) VALUES
  ('gudang_nama_pengirim', ''),
  ('gudang_telepon', ''),
  ('gudang_alamat', ''),
  ('gudang_kelurahan', ''),
  ('gudang_kecamatan', ''),
  ('gudang_kota', ''),
  ('gudang_provinsi', ''),
  ('gudang_kode_pos', ''),
  ('gudang_titik_peta', ''),
  ('berat_kemasan_gram', '0');

SET FOREIGN_KEY_CHECKS = 1;
