-- Harga grosir per barang (tanpa varian). Dijalankan sekali di database yang sudah hidup.
ALTER TABLE produk ADD COLUMN grosir TEXT NULL AFTER diskon;
