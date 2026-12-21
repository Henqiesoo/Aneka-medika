-- Untuk database yang SUDAH berjalan (anekamedica.id, dipasang 21 Des 2026).
-- Menambah kolom kurir Biteship di pesanan dan tabel kutipan ongkir. Aman dijalankan sekali.
ALTER TABLE pesanan
  ADD COLUMN kurir_kode   VARCHAR(30) NOT NULL DEFAULT '' AFTER kurir,
  ADD COLUMN layanan_kode VARCHAR(30) NOT NULL DEFAULT '' AFTER kurir_kode,
  ADD COLUMN biteship_id  VARCHAR(60) NOT NULL DEFAULT '' AFTER resi;

CREATE TABLE IF NOT EXISTS ongkir_kutip (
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
