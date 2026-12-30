# Tahap 28–29 | Kesiapan organisasi dan analisis operasional

[Indeks](README.md) · [Uji penerimaan](03-verifikasi.md)

## 28A · Periksa kesiapan berdasarkan transaksi yang bisa dilakukan | P1

**Masalah** — [Pemeriksaan kesiapan](../../app/Services/TenantReadinessService.php) menghitung baris pada tabel. Satu sumber nonaktif tetap menambah hasil hitung. Pengguna membutuhkan jawaban apakah formulir benar-benar bisa diselesaikan.

| Proses | Pemeriksaan yang diusulkan | Aksi bila terhambat |
|---|---|---|
| Pencatatan B3 | Jenis aktif dengan induk yang sah dan sumber yang dapat dipilih sesuai aturan formulir | Buka sumber atau jenis yang bermasalah |
| Pengangkutan | Pilihan vendor sesuai peran, masa berlaku dan perjanjian yang disyaratkan | Tinjau vendor dan perjanjian |
| Produksi FABA | Modul tersedia dan opsi transaksi siap | Jelaskan konfigurasi yang belum lengkap |
| Pemanfaatan FABA | Bedakan persyaratan tujuan internal, peruntukan dan vendor eksternal sesuai jenis transaksi | Buka referensi yang hilang |
| Paket awal | Skema tujuan dan tabel pemetaan tersedia | Bila belum tersedia, informasikan Admin. Jangan menjalankan migrasi dari halaman |

- [x] Gunakan aturan yang sama dengan validasi formulir. Hindari syarat tambahan untuk referensi opsional. Jangan memblokir seluruh organisasi karena satu modul belum siap.
- [x] Pisahkan status teknis, kelengkapan referensi dan hambatan sementara seperti bulan terkunci. Bedakan belum ada data, semua data nonaktif dan referensi kedaluwarsa.
- [x] Gunakan [halaman Organisasi](../../resources/js/pages/admin/Organizations.vue) untuk ringkasan Super Admin. Sediakan halaman induk Data master lokal dengan kelompok B3, Mitra dan FABA. Tampilkan masalah dan tautan perbaikan untuk Supervisor dan Koordinator.
- [x] Untuk Operator tampilkan pesan konkret, misalnya “Belum ada sumber aktif. Hubungi Koordinator Unit A.” Pertahankan draf dan sediakan “Muat ulang pilihan”.
- [x] Pertahankan pratinjau [paket awal](../../app/Services/MasterStarterPackageInstaller.php). Tampilkan konflik dan referensi induk yang belum terhubung. Pemasangan ulang tidak boleh mengaktifkan ulang entri lokal atau mengubah transaksi lama.

**Lulus** — Menonaktifkan sumber terakhir mengubah kesiapan B3, tetapi produksi FABA tetap dapat digunakan. Mengaktifkan satu sumber memperbarui status dan pilihan. Organisasi B tidak berubah.

## 28B · Percepat daftar organisasi dan Tim | P1, setelah 28A

- [x] Catat jumlah kueri, durasi respons serta ukuran data awal untuk 1, 10 dan 50 organisasi sintetis, dan 10, 100 serta 1.000 anggota. Ulangi dengan kondisi pengujian yang sama.
- [x] Pada [controller organisasi](../../app/Http/Controllers/Admin/OrganizationsController.php) terapkan paginasi sebelum pemeriksaan rinci. Untuk jawaban ya/tidak gunakan pemeriksaan keberadaan. Hindari menghitung seluruh riwayat transaksi pada setiap kunjungan.
- [x] Pada [layanan Tim](../../app/Services/TeamPasswordResetService.php) terapkan filter organisasi terlebih dahulu, lalu pencarian nama, peran, status, penghitungan dan paginasi. Hitung izin aktor sekali per permintaan bila identik untuk seluruh baris. Tetap cek ulang izin saat tindakan dikirim.
- [x] Pada [halaman Tim](../../resources/js/pages/waste-management/Team.vue) tampilkan nama, peran dan aksi dalam satu kartu ponsel. Alamat tetap tersamarkan. Tunjukkan organisasi pada dialog konfirmasi. Hindari gulir horizontal untuk menemukan tombol reset.
- [x] Jika ada cache, pisahkan berdasarkan organisasi dan hak akses. Batalkan saat master, peran atau keanggotaan berubah. Jangan menyimpan token reset dalam cache tampilan.

**Lulus** — Menambah anggota di luar halaman aktif tidak menambah satu kueri per anggota. Respons hanya memuat halaman yang diminta. Perubahan peran setelah dialog dibuka tetap diperiksa sebelum email dikirim.

## 29A · Dari indikator ke daftar penyebab | P2

Gunakan [perhitungan yang sudah ada](../../app/Services/DashboardAnalysis.php). Sebelum membuat komponen baru, periksa apakah grafik atau daftar yang tersedia dapat dipakai kembali.

| Indikator | Definisi awal | Ketika dipilih |
|---|---|---|
| Rencana terlambat | Tanggal rencana sebelum hari operasional, masih dapat dijalankan dan memiliki sisa. Pisahkan realisasi menunggu pemeriksaan | Kalender terfilter dan daftar rencana terkait |
| Ketepatan pengangkutan | Jumlah rencana jatuh tempo yang terpenuhi tepat waktu dibagi rencana yang jatuh tempo dalam periode. Nyatakan perlakuan penutupan parsial dan perubahan jadwal | Daftar tepat waktu dan terlambat dengan tanggal pembanding |
| Umur antrean pemeriksaan | Selisih waktu saat ini dengan pengajuan terakhir yang masih menunggu. Tampilkan median dan yang tertua | Antrean terlama dahulu |
| Penyebab pengembalian | Jumlah keputusan pengembalian per kategori alasan. Pisahkan jumlah keputusan dari jumlah transaksi unik | Daftar transaksi yang dapat ditinjau pengguna |
| Sisa kapasitas FABA | Kapasitas berlaku dikurangi stok disetujui per material dan lokasi yang tersedia | Detail komponen saldo dan transaksi sumber |

- [x] Pilih dua indikator pertama untuk iterasi awal. Pertahankan organisasi, rentang waktu, satuan dan filter saat kembali dari detail.
- [x] Jika pembagi nol, tampilkan “Belum ada rencana jatuh tempo”. Jangan mencampur kg, liter dan ton. Jika data kapasitas belum diatur, tampilkan “Kapasitas belum diatur”.
- [x] Batasi indikator dan daftar memakai izin identik. Uji dari tautan langsung. Sembunyikan analisis organisasi dari Operator.
- [ ] Untuk kategori pengembalian, sepakati daftar alasan bersama pemeriksa. Pertahankan catatan bebas untuk konteks. Tandai data lama tanpa kategori sebagai “Belum diklasifikasikan”.

**Lulus** — Bila ada empat rencana jatuh tempo dan tiga selesai tepat waktu, angka 75% membuka empat rencana dengan tiga hasil tepat waktu. Filter yang sama pada laporan menghasilkan angka identik.

## 29B · Peringatan stok FABA yang bisa dijelaskan | P2, setelah 29A

1. Tampilkan periode data, material, satuan, stok, kapasitas, tanggal pembaruan dan jumlah hari dengan transaksi. Periksa pengaruh koreksi dan hari tanpa aktivitas.
2. Bandingkan laju bersih berdasarkan hari kalender dengan hari aktif pada data uji. Pilih definisi bersama pemilik operasi dan pakai konsisten pada web dan mobile.
3. Berikan estimasi hari menuju penuh hanya jika laju bersih positif, kapasitas valid dan data cukup. Untuk stok melebihi kapasitas tampilkan kelebihan aktual. Jangan memberi tanggal pasti bila data tidak memadai.
4. Tambahkan tindakan “Tinjau pemanfaatan” bagi pengguna berizin. Hindari pengiriman notifikasi berulang untuk kondisi yang belum berubah.

**Lulus** — Stok sintetis 80 ton, kapasitas 100 ton dan laju bersih 2 ton per hari menghasilkan estimasi 10 hari. Laju nol, data minim, kapasitas kosong dan stok berlebih memiliki pesan berbeda. Tidak ada peringatan lintas organisasi.
