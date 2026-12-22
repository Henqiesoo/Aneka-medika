-- Varian yang disimpan tapi tidak tampil di toko (mis. varian merek lama monotes).
-- Jalankan sekali di database yang sudah berjalan (phpMyAdmin > SQL). Tidak menghapus data.
ALTER TABLE produk_varian ADD COLUMN arsip TINYINT(1) NOT NULL DEFAULT 0 AFTER berat_gram;
