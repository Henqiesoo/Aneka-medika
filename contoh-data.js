/* HANYA UNTUK CONTOH TAMPILAN. Tidak dipasang di anekamedica.id.
   Semua jawaban server di bawah adalah data contoh: tidak memanggil kurir, tidak mencatat pesanan, tidak membuka WhatsApp. */
(function () {
  window.TOKO.database = true;
  window.TOKO.chat.endpoint = "";
  const kosong = !localStorage.getItem("anekamedica-pesanan");
  if (kosong || /[?&]ulang/.test(location.search)) {
    localStorage.setItem("anekamedica-pesanan", JSON.stringify([{ id: "18", v: "", qty: 2 }, { id: "19", v: "", qty: 3 }]));
    localStorage.setItem("anekamedica-alamat", JSON.stringify({ name: "Pembeli Contoh", phone: "081234567890", address: "Jl. Contoh No. 1", kecamatan: "Gambir", city: "Jakarta Pusat", pos: "10110" }));
  }
  const layanan = [["JNE Reguler", 10000, "1-2 hari"], ["J&T EZ", 10000, "2-3 hari"], ["JNE YES", 18000, "1 hari"]]
    .map((l, i) => ({ kutip: "contoh" + i, label: l[0], harga: l[1], durasi: l[2] }));
  const asli = window.fetch.bind(window);
  const jawab = (isi, status) => Promise.resolve(new Response(JSON.stringify(isi), { status: status || 200, headers: { "Content-Type": "application/json" } }));
  window.fetch = async function (url, opsi) {
    const u = String(url);
    if (u.startsWith("/api/produk.php")) return asli("/data/produk.json");
    if (u.startsWith("/api/toko.php")) return jawab({ rekening: [{ bank: "BCA", noRek: "(nomor rekening toko)", atasNama: "(nama pemilik rekening)" }] });
    if (u.startsWith("/api/ongkir.php")) return opsi && opsi.method === "POST" ? jawab({ berat: 500, layanan }) : jawab({ aktif: !/[?&]manual/.test(location.search), instan: false });
    if (u.startsWith("/api/pesanan.php")) {
      const d = await (await asli("/data/produk.json")).json();
      const item = JSON.parse(opsi.body).item.map((i) => {
        const p = d.produk.find((x) => String(x.kode) === String(i.id));
        const g = (p.grosir || []).filter((t) => i.qty >= t.min).pop();
        const v = (p.varian || []).find((x) => x.nama === i.v);
        return { id: p.kode, nama: p.nama, varian: i.v, qty: i.qty, harga: v ? v.harga || p.harga : g ? g.harga : p.harga };
      });
      return jawab({ kode: "AM-CONTOH-0001", item });
    }
    return asli(url, opsi);
  };
  window.open = function () { return { opener: null, close() {}, location: { set href(u) { window.pesanWaContoh = decodeURIComponent(u.split("text=")[1] || ""); } } }; };
})();
