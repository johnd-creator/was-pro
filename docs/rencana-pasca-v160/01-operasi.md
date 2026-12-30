# Tahap 26–27 | Pekerjaan harian dan pengangkutan

[Indeks](README.md) · [Uji penerimaan](03-verifikasi.md)

## 26A · Hitung seluruh revisi B3 | P0

**Cerita pengguna** — Sebagai Operator, saya ingin melihat jumlah pekerjaan yang sebenarnya dan membuka daftar lengkap tanpa mencari filter lagi.

- [ ] Reproduksi dengan delapan catatan ditolak yang belum ditindaklanjuti, dua menunggu pemeriksaan dan satu revisi milik rekan. Simpan tangkapan layar awal.
- [x] Di [UnifiedDashboardService](../../app/Services/UnifiedDashboardService.php), gunakan aturan kepemilikan dan pengecualian revisi yang sudah ditangani dari `operatorWasteFollowUps()`. Pisahkan status revisi dari menunggu. Hitung seluruh hasil sebelum membatasi daftar.
- [x] Gunakan satu sumber aturan untuk penghitung, cuplikan, dan daftar lengkap. Urutkan berdasarkan waktu penolakan terlama, lalu ID sebagai pembeda. Jika waktu penolakan belum tersedia, dokumentasikan pilihan waktu pengganti.
- [x] Di [Dashboard.vue](../../resources/js/pages/Dashboard.vue) tampilkan maksimal lima pekerjaan awal dan “Lihat semua (8)”. Buka daftar dengan filter yang sama melalui Wayfinder. Pertahankan filter saat kembali.
- [x] Setelah pengajuan ulang berhasil, muat ulang jumlah dan daftar. Saat gagal, pertahankan isian. Jangan menampilkan “Tidak ada revisi” ketika permintaan gagal.

**Lulus** — Delapan pekerjaan menghasilkan angka 8, lima baris awal dan delapan di daftar lengkap. Setelah satu diajukan ulang angkanya menjadi 7. Catatan rekan dan organisasi lain tidak memengaruhi hasil.

## 26B · Satukan revisi B3, FABA dan realisasi angkut | P0, setelah 26A

- [x] Petakan status ditolak, hak edit, kunci periode dan tautan edit untuk setiap jenis transaksi. Mulai dari [FabaMovement](../../app/Models/FabaMovement.php), [produksi](../../app/Http/Controllers/WasteManagement/FabaProductionMovementsController.php) dan [pemanfaatan](../../app/Http/Controllers/WasteManagement/FabaUtilizationMovementsController.php). Periksa aturan realisasi angkut sebelum menawarkan aksi.
- [x] Bentuk item tugas dengan jenis, ID, nomor referensi, waktu, jumlah, satuan, alasan pemeriksa dan tindakan yang diizinkan. Gunakan gabungan jenis dan ID untuk mencegah duplikasi. Lindungi tautan dan isi respons di server.
- [x] Bedakan “Perlu diperbaiki”, “Menunggu pemeriksaan”, dan “Perlu bantuan”. Transaksi terkunci masuk kelompok bantuan, tanpa tombol edit. Pengajuan bulanan hanya untuk peran berizin. Jangan menyebut pemeriksa sebagai Supervisor bila keputusan dibuat Koordinator.
- [x] Tampilkan alasan singkat dan tombol “Perbaiki” langsung ke transaksi. Sediakan akses ke alasan lengkap. Kembalikan fokus ke pekerjaan berikutnya setelah berhasil.
- [x] Samakan hitungan web dan [ringkasan mobile](../../app/Http/Controllers/Api/MobileOperationsController.php). Tambahkan bidang secara kompatibel, dokumentasikan respons kosong dan uji klien lama. Jangan membuka akses rekap bulanan untuk menyelesaikan revisi harian.

**Lulus** — Satu revisi B3, satu pemanfaatan ditolak dan satu produksi terkunci menghasilkan dua pekerjaan yang dapat diperbaiki dan satu permintaan bantuan. Pengajuan ulang tidak menciptakan transaksi ganda.

### Sketsa beranda Operator

Contoh data sintetis. Tampilkan bagian yang sesuai dengan hak pengguna.

```text
Unit A · Operator                              Hari ini
[ + Catat limbah B3 ]

Perlu diperbaiki (8)                     [Lihat semua]
B3 · WR-021 · Oli bekas · 20 L
Lengkapi sumber limbah.                     [Perbaiki]

FABA · Pemanfaatan · 4 ton
Lampiran belum terbaca.                     [Perbaiki]

Jadwal angkut (2)
WR-018 · Oli bekas · Sisa 90 L
Bengkel · 30 Des · Terlambat         [Catat realisasi]

[Input produksi]                         [Pemanfaatan]
```

## 27A · Kenali rencana sebelum mencatat realisasi | P0

1. Di [DashboardAnalysis](../../app/Services/DashboardAnalysis.php), tambahkan nomor catatan, jenis limbah dan sumber yang boleh dilihat dari relasi rencana. Muat relasi sekaligus. Periksa struktur aktual sebelum menambah kolom baru.
2. Tampilkan nomor dan jenis sebagai judul, sisa beserta satuan, sumber, tanggal lokal serta label keterlambatan. Tampilkan vendor hanya jika sudah ditentukan dan boleh dibaca. Hindari UUID sebagai judul.
3. Pisahkan “Terlambat” dari “Hari ini”. Gunakan tanggal operasional yang sama pada kalender, beranda, API dan formulir. Sediakan tautan ke kalender mendatang.
4. Pertahankan pasangan rencana dan catatan saat membuka formulir. Jangan membuka seluruh riwayat milik rekan hanya untuk menampilkan identitas tugas.
5. Periksa ulang sisa kuantitas ketika menyimpan. Bedakan jumlah yang sedang diperiksa dari jumlah disetujui. Jika saldo berubah, pertahankan isian dan tampilkan sisa terbaru.

**Lulus** — Operator dapat memilih rencana yang benar dari dua jadwal bertanggal dan bersisa sama. Realisasi parsial memperbarui sisa. Permintaan ganda atau bersamaan tidak boleh membuat total melebihi alokasi.

## 27B · Serah terima shift dan pergantian Koordinator | P1, perlu keputusan pemilik proses

- [ ] Uji perubahan peran dan penonaktifan Koordinator setelah persetujuan rencana. Catat efek pada kalender, daftar, API dan tombol realisasi. Jangan menghapus relasi pembuat historis.
- [x] Jika sistem tetap memakai antrean bersama, tampilkan status “Sedang dikerjakan” dengan petugas dan waktu mulai. Jika organisasi memilih penugasan, simpan penanggung jawab terpisah dari pembuat dan pemberi persetujuan.
- [x] Usulkan alur “Ambil tugas → Kerjakan → Selesai” dan “Serahkan tugas” dengan alasan, tujuan, sisa serta konfirmasi penerima. Definisikan penanganan shift berakhir dan perangkat kehilangan koneksi.
- [x] Gunakan transaksi atomik saat dua petugas mengambil tugas yang sama. Log perubahan penanggung jawab, waktu, alasan dan organisasi. Supervisor dapat meninjau tugas tanpa penanggung jawab. Jangan memperluas hak ke organisasi lain.
- [x] Bila perlu tabel baru, gunakan migrasi tenant tambahan, fitur nonaktif secara bawaan dan rencana pemulihan. Rencana lama tetap terlihat oleh pengawas tanpa mengarang penugasan historis.

**Lulus** — Dua petugas tidak dapat memegang klaim eksklusif yang sama. Serah terima tidak mengubah jumlah, status persetujuan, pembuat awal atau histori realisasi. Saat fitur dimatikan, jalur kerja yang telah disetujui tetap tersedia.
