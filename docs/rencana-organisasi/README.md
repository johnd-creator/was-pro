# WASPRO | Rencana perbaikan organisasi dan pengalaman pengguna

**Status** — Rencana implementasi dan uji penerimaan. Bagian temuan mendeskripsikan kondisi awal. Kode baru memerlukan aktivasi terpisah untuk instalasi lama.

### Persiapan aktivasi

1. Tinjau daftar izin global dan paket dalam `config/master_starter_package.php` bersama pemilik proses. Verifikasi kode limbah, masa simpan dan sumber sebelum memilih paket. Jangan gunakan paket sebagai penetapan standar kepatuhan. Siapkan cadangan teruji sesuai [QA-03](04-verifikasi.md).
2. Periksa migrasi tertunda per organisasi. Pemasang paket memerlukan `2026_12_23_000001_create_master_package_entries_table.php`. Jangan mengaktifkan paket pada organisasi yang belum siap. Pembuatan organisasi tanpa paket tetap tersedia.
3. Jalankan `php artisan permissions:sync-standard --dry-run` di lingkungan yang disetujui. Tinjau selisih per peran dan dampak seluruh organisasi. Setelah otorisasi perubahan global, jalankan `php artisan permissions:sync-standard` lalu ulangi pratinjau. Izin review catatan Koordinator untuk instalasi lama merupakan keputusan terpisah. Periksa hak kustom secara manual.
4. Pastikan broker email, tabel audit publik, sesi database, dan klien mobile mendukung batas akses baru. Klien harus menangani ketiadaan bagian FABA pada dashboard Operator dan penolakan ekspor. Uji login ulang, pengiriman tautan dan pencabutan sesi pada dua akun uji.
5. Super Admin membuka Organisasi → Paket awal untuk melihat kandidat tiap organisasi. Konfirmasikan kode hanya untuk organisasi yang disetujui. Vendor, kontrak, saldo, dan transaksi dikelola terpisah.

### Acuan audit

 Acuan v1.5.1, commit `c4ff6f5`, serta perubahan lokal saat audit. Audit dilakukan pada kode web, backend dan API. Hak aktual produksi, penggunaan di lapangan dan aplikasi Android perlu diverifikasi terpisah. Nomor tiket di bawah dipakai juga untuk pengujian.

## Keputusan utama

Pertahankan satu skema PostgreSQL per organisasi. Saat organisasi dibentuk, salin paket awal yang disetujui satu kali. Supervisor dan Koordinator mengelola salinan organisasinya. Operator hanya memilih nilai aktif saat bekerja. Perubahan milik A tidak boleh mengubah B, templat pusat atau arti laporan lama.

Jadikan **Hari ini** sebagai halaman pertama Operator. Cukup tampilkan tugas yang boleh dikerjakan, pekerjaan yang perlu diperbaiki, dan akses ke riwayat sendiri. Pindahkan analisis dan administrasi ke peran yang membutuhkannya.

## Mengapa saat ini membingungkan

| Temuan yang bisa diperiksa di repositori | Dampak dan tindak lanjut |
|---|---|
| [TenantService](../../app/Services/TenantService.php) membuat skema dan menjalankan migrasi. [SetTenantSchema](../../app/Http/Middleware/SetTenantSchema.php) membedakan web Super Admin dan API. Jalur pembuatan organisasi belum memanggil pemasang paket master umum. | Keberadaan tabel belum menjamin pilihan siap dipakai. Verifikasi konteks sebelum mengisi data. Tidak ditemukan dasar untuk menyimpulkan data produksi tercampur. |
| [RolePermissionsSeeder](../../database/seeders/RolePermissionsSeeder.php) memberi Operator `waste_records.view_all`, baca master, koreksi stok, rekap, pengajuan bulanan dan ekspor FABA. [Rute B3](../../routes/waste-management.php) menerima `view_own` juga untuk dashboard, laporan, neraca dan ekspor. | Mencabut `view_all` saja masih menyisakan banyak halaman. Pisahkan akses transaksi, analitik dan ekspor. |
| Supervisor sudah dapat membuat dan mengedit master B3. [Koordinator](../../database/seeders/CoordinatorRoleSeeder.php) umumnya hanya membaca. [Master FABA](../operational-tools-activation.md) memerlukan pemberian izin tersendiri. Sumber memakai izin kategori meski tabelnya terpisah. | Selaraskan hak pengelola. Pisahkan sumber dari kategori pada UI dan otorisasi. |
| [Navigasi](../../resources/js/lib/app-navigation.ts) memuat tiga dashboard, label “Vendors” dan “Administration”, serta tidak menyediakan entri langsung kategori dan karakteristik. [Beranda](../../resources/js/pages/Dashboard.vue) memadukan pilihan modul, periode dan ringkasan. | Operator perlu memilah informasi sebelum bekerja. Pengelola sulit menemukan referensi pembentuk jenis limbah. |
| [Halaman pengguna](../../resources/js/pages/admin/Users.vue) merender Ubah, Kata sandi dan Hapus dengan pembatasan utama pada target Super Admin. [Controller](../../app/Http/Controllers/Admin/UsersController.php) sudah menyaring organisasi, sedangkan [rute](../../routes/web.php) mensyaratkan `users.edit` dan controller memeriksa hak kelola. | Tombol bisa terlihat meski tindakan ditolak. Pisahkan pengiriman tautan reset dari edit akun. |
| [Dashboard API](../../app/Http/Controllers/Api/BootstrapController.php) menghitung total B3 dan rekap FABA pada respons dasar. [Pilihan formulir](../../routes/api.php) terpisah dari endpoint pengelolaan master. | Menyembunyikan menu masih menyisakan ringkasan organisasi di ponsel. Batasi kueri dan respons sesuai tugas. |

## Matriks sasaran untuk peran standar

Semua kolom terbatas pada organisasi akun aktif. Tanda — berarti menu disembunyikan dan permintaan ditolak. Izin tiap modul tetap mengikuti aktivasi organisasi.

| Aktivitas | Operator | Koordinator | Supervisor |
|---|---|---|---|
| Catatan B3 | Buat, perbaiki dan ajukan milik sendiri | Lihat organisasi, siapkan dan tinjau sesuai izin | Tinjau organisasi |
| Rencana angkut | Lihat jadwal yang boleh dijalankan | Buat, jadwalkan dan ajukan sesuai status | Putuskan sesuai izin |
| Realisasi angkut | Catat dan ajukan yang diizinkan | Pantau dan tindak lanjuti | Tinjau dan putuskan |
| Produksi dan pemanfaatan FABA | Input harian dan perbaiki milik sendiri saat diizinkan | Pantau dan siapkan rekap | Tinjau |
| Koreksi stok dan tutup bulan | — | Siapkan dan ajukan sesuai izin | Putuskan sesuai izin |
| Analitik, neraca, laporan dan ekspor | — | Sesuai izin khusus | Sesuai izin khusus |
| Master B3, vendor, perjanjian dan FABA | Pilihan formulir saja | Lihat, tambah, ubah, nonaktifkan | Sama |
| Direktori tim dan reset | — | Lihat tim lokal, reset Operator | Lihat tim lokal, reset Operator dan Koordinator |
| Buat/hapus akun, ubah peran, atur organisasi atau hak global | — | — | — |

**Batas keputusan.** Hierarki reset di atas adalah usulan konservatif. Reset diri lewat pemulihan pribadi. Admin organisasi mempertahankan kewenangan lokal yang sah. Pengelolaan peran global tetap pada Super Admin sesuai [RolesController](../../app/Http/Controllers/Admin/RolesController.php). Perubahan izin global berdampak pada semua organisasi yang memakai peran itu. Kustomisasi data master per organisasi tidak memerlukan salinan peran.

Perubahan lokal pada Koordinator menambahkan persetujuan catatan B3. Pisahkan keputusan itu dari proyek ini. Jangan memberi persetujuan baru melalui pemasangan izin master atau reset. Pertahankan pemisahan pembuat dan pemeriksa. Bila tim butuh serah terima antarshift, gunakan daftar tugas terbatas, tanpa membuka semua catatan.

## Urutan pengerjaan

1. [Akses dan pemulihan akun](01-akses.md) — kerjakan AK-01 dan AK-02 dulu. Siapkan AK-03 setelah batas organisasi lulus uji.
2. [Master per organisasi](02-master.md) — kerjakan MD-01 sampai MD-03. Gunakan dua organisasi uji dari AK-01.
3. [Alur dan antarmuka](03-antarmuka.md) — kerjakan UX-01 sampai UX-03. Prototipe dapat dimulai setelah matriks disepakati.
4. [Uji penerimaan dan aktivasi](04-verifikasi.md) — jalankan kasus terkait pada setiap tiket. Aktifkan perubahan hak setelah web dan mobile siap.

Satu tiket per perubahan terfokus. Junior mengerjakan implementasi dan bukti uji. Reviewer memeriksa pembatasan organisasi, perubahan hak global, pemulihan akun dan prosedur produksi. Pemilik proses menyetujui isi paket awal, hierarki reset, aturan serah terima shift dan keputusan review B3 sebelum aktivasi.
