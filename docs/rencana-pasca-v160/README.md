# WASPRO | Audit ulang dan rencana setelah v1.6.0

30 Desember 2026 · Acuan commit `4bc1c96` · Usulan tahap 26–30 untuk junior developer

**Keputusan yang disarankan** — Mulai dengan keakuratan antrean Operator dan kejelasan jadwal angkut. Berikutnya perbaiki pemeriksaan kesiapan organisasi. Uji kebutuhan penugasan per shift sebelum mengubah siapa yang boleh merealisasikan rencana. Tunda penambahan grafik sampai tim dapat menindaklanjuti angka yang ditampilkan.

Audit ini membaca kode web, backend, rute API, dan rencana [tahap sebelumnya](../rencana-organisasi/README.md). Temuan menjelaskan perilaku kode dan risiko yang perlu direproduksi. Belum ada observasi pengguna lapangan, pemeriksaan data produksi, atau pengujian aplikasi Android pada audit ini. Implementasi v1.7.0 dan bukti pengujian lokal dirangkum di [catatan verifikasi](03-verifikasi.md#hasil-implementasi-v170). Tidak ada deployment, migrasi, atau sinkronisasi izin produksi dalam cakupan pekerjaan ini.

## Temuan dan dampak

| Bukti pada v1.6.0 | Dampak yang perlu diuji | Tiket |
|---|---|---|
| [Layanan beranda](../../app/Services/UnifiedDashboardService.php) membatasi daftar tugas B3 Operator hingga lima. [Halaman beranda](../../resources/js/pages/Dashboard.vue) menghitung revisi dari panjang daftar tersebut. | Delapan revisi dapat terlihat sebagai lima. Pengguna bisa berhenti sebelum pekerjaannya selesai. | 26A |
| Tugas FABA Operator diambil dari pengajuan bulanan miliknya. Bagian revisi di beranda hanya membaca tugas B3. [Izin standar](../../database/seeders/RolePermissionsSeeder.php) memusatkan Operator pada transaksi harian. | Produksi atau pemanfaatan yang ditolak tidak mendapat jalur perbaikan langsung dari beranda. | 26B |
| [Jadwal harian](../../app/Services/DashboardAnalysis.php) mengirim ID, tanggal, keterlambatan, sisa dan satuan. Kartu Operator menampilkan tanggal dan sisa. | Dua rencana pada hari yang sama dengan volume serupa sulit dibedakan sebelum membuka formulir. | 27A |
| [HaulingPlans](../../app/Services/HaulingPlans.php) memeriksa peran aktif pembuat rencana. Operator yang memenuhi syarat dalam organisasi tidak dibedakan berdasarkan penugasan per orang. | Perlu memastikan rencana tidak hilang saat Koordinator berganti peran dan dua shift tidak mengambil tugas yang sama. | 27B |
| [TenantReadinessService](../../app/Services/TenantReadinessService.php) menghitung baris tanpa filter aktif. Keputusan kelengkapan terutama memakai jumlah kategori, jenis, dan sumber. | Status siap bisa muncul ketika semua sumber sudah dinonaktifkan. Tabel transaksi ikut dihitung saat membuka daftar organisasi. | 28A |
| [Daftar organisasi](../../app/Http/Controllers/Admin/OrganizationsController.php) memeriksa kesiapan tiap organisasi. [Direktori Tim](../../app/Services/TeamPasswordResetService.php) mengambil semua anggota sebelum penyaringan di halaman. | Waktu tunggu berpotensi meningkat seiring pertumbuhan organisasi dan tim. Belum ada pengukuran latensi. | 28B |
| [Analisis dashboard](../../app/Services/DashboardAnalysis.php) sudah menghitung tren jenis B3, ketepatan rencana dan laju stok FABA. | Nilai tambah berikutnya adalah mengetahui transaksi penyebab masalah dan tindakan yang tersedia. | 29A–B |

## Urutan eksekusi

| Tahap | Prioritas | Hasil | Prasyarat |
|---|---|---|---|
| 26 | P0 | [Antrean revisi lintas modul](01-operasi.md) dengan jumlah yang dapat dipercaya | Data uji dua organisasi |
| 27 | P0 untuk identitas jadwal, P1 untuk shift | [Jadwal yang mudah dibedakan dan serah terima](01-operasi.md) | 27A dapat berjalan bersama 26. Aktifkan 27B hanya sesudah keputusan operasional |
| 28 | P1 | [Kesiapan master dan direktori tim](02-organisasi-dan-analisis.md) | Bisa dimulai setelah data uji tersedia |
| 29 | P2 | [Analisis yang terhubung dengan transaksi](02-organisasi-dan-analisis.md) | Definisi metrik, filter dan izin sudah konsisten |
| 30 | Wajib pada setiap tahap | [Pengujian dan evaluasi pengguna](03-verifikasi.md) | Ambil pengukuran awal sebelum mengubah UI |

**Batas paket pertama** — 26A, 26B, 27A, 28A dan pengujian terkait. Usulan ini memungkinkan perbaikan harian tanpa mengubah kebijakan penugasan. Setiap tiket dikerjakan sebagai perubahan terfokus dengan bukti sebelum dan sesudah.

## Keputusan yang diperlukan dari pemilik proses

1. Apakah jadwal berlaku untuk semua Operator yang berwenang dalam satu organisasi, per shift, atau per orang? Pertahankan cakupan saat ini sampai disepakati.
2. Siapa yang menerima tugas terbuka saat Koordinator dinonaktifkan? Usulan awal berupa antrean Supervisor untuk penetapan ulang dengan alasan.
3. Modul apa yang wajib siap di tiap organisasi? Pisahkan B3, pengangkutan, produksi FABA dan pemanfaatan FABA. Organisasi yang tidak memakai suatu modul tidak perlu melengkapi referensinya.
4. Berapa batas waktu respons pemeriksa dan ambang peringatan stok? Jangan menetapkan angka operasional secara sepihak. Tampilkan umur aktual dan kualitas data selama batas belum disepakati.
