# WASPRO v1.7.0 | Audit UI/UX dan rencana tahap 31–35

**30 Desember 2026 · Baseline [ca1eba4](https://github.com/johnd-creator/was-pro/commit/ca1eba426607cd9546bbff3c6b16ecbd670268a7) · Status usulan, belum diimplementasikan**

**Keputusan yang disarankan** — Dahulukan tiga hal. Hilangkan tindakan yang akan ditolak server, bedakan jadwal serupa sebelum pengguna mengetuknya, lalu pastikan angka antrean bisa ditelusuri sampai transaksi terakhir. Sesudah itu, sederhanakan pekerjaan harian masing-masing peran.

| Peran | Pertanyaan saat membuka aplikasi | Yang seharusnya langsung tersedia |
|---|---|---|
| Operator | Apa yang harus saya catat, perbaiki, atau angkut hari ini? | Catat B3, produksi dan pemanfaatan FABA sesuai izin, jumlah revisi, jadwal jatuh tempo |
| Koordinator | Catatan mana yang perlu diperiksa dan kapan bisa diangkut? | Antrean catatan B3, kalender, buat rencana, hambatan data master |
| Supervisor | Keputusan apa yang menunggu saya dan apa risikonya? | Antrean keputusan lintas modul, umur pengajuan, jadwal terlambat dan akses bukti |

## Cara audit dan batas kesimpulan

Audit mencakup kode Vue, controller, rute, izin standar dan bukti visual [tahap 26–30](rencana-pasca-v160/03-verifikasi.md). Simulasi baru menggunakan Chrome lokal, aset hasil build, data sintetis dan izin dari [RolePermissionsSeeder](../database/seeders/RolePermissionsSeeder.php) serta [CoordinatorRoleSeeder](../database/seeders/CoordinatorRoleSeeder.php). Layar 390 × 844 dan 768 × 1024 dipakai untuk membuka beranda dan dialog kalender. Beranda Supervisor diperiksa dengan penugasan mati serta dibandingkan dengan gambar saat fitur aktif.

**Teramati** berarti terlihat pada simulasi atau tangkapan layar. **Kode** berarti ditemukan dari alur implementasi. Dampak terhadap waktu, jumlah kesalahan dan kenyamanan masih perlu diuji dengan pengguna lapangan. Tidak ada transaksi nyata, pengujian aplikasi Android, perubahan izin atau akses produksi. Data dan tanggal contoh bukan indikator kinerja organisasi.

Pertahankan kalender dan Agenda yang sudah tersedia, draf terikat akun dan organisasi, koreksi langsung dari antrean, persetujuan terpisah dari pembuat, validasi saldo di server, penyamaran email dan riwayat keputusan. Penugasan shift tetap opsional. Semua tiket harus berfungsi saat fitur itu mati.

## Temuan utama

| ID | Bukti yang dapat diperiksa | Risiko bagi pengguna | Tiket |
|---|---|---|---|
| A1 | **Teramati + kode.** Operator dengan izin standar bisa membuka “Buat rencana” di kedua ukuran layar. [Halaman kalender](../resources/js/pages/waste-management/hauling-plans/Index.vue) memakai `waste_hauling.submit`, sedangkan [rute simpan](../routes/waste-management.php) meminta `hauling_plans.manage`. | Operator dapat mengisi formulir yang tidak berhak disimpan. Tidak ditemukan bukti bahwa izin server dapat dilewati. | 31A |
| A2 | **Teramati + kode.** Dua baris “Jadwal angkut terlewat” tampil sama persis, tanggal 29 Desember dan sisa 90 L. [ActionCenter](../resources/js/components/waste-management/ActionCenter.vue) hanya menampilkan tanggal dan sisa meskipun [layanan dashboard](../app/Services/DashboardAnalysis.php) sudah menyediakan nomor, jenis dan sumber. | Supervisor harus membuka beberapa detail untuk menemukan jadwal yang benar. | 31B |
| A3 | **Kode.** [UnifiedDashboardService](../app/Services/UnifiedDashboardService.php) membatasi tugas B3 dan FABA sebelum dikirim. [Beranda](../resources/js/pages/Dashboard.vue) menggabungkan B3, angkut dan FABA lalu mengambil empat teratas. “Lihat semua” pada ActionCenter hanya memperluas data yang sudah dikirim. | Empat tugas B3 dapat menutupi keputusan FABA pada cuplikan utama. Jumlah cuplikan bisa dianggap sebagai total. | 31C |
| A4 | **Teramati.** Dengan delapan revisi, tiga tombol status tersusun vertikal dan lima cuplikan memenuhi layar pertama Operator. Jadwal dan dua tindakan FABA berada di bawahnya. | Pekerjaan rutin sulit ditemukan saat antrean panjang. | 32A |
| A5 | **Kode.** [Formulir B3](../resources/js/components/waste-management/CreateWasteRecordForm.vue) menyimpan draf. Pengajuan pemeriksaan dilakukan dari [detail catatan](../resources/js/pages/waste-management/records/Show.vue). | Pengguna baru berisiko menganggap draf sudah masuk antrean pemeriksa. | 32B |
| A6 | **Teramati + kode.** Beranda Koordinator mendahulukan “Kesiapan data master” dan “Analisis pengangkutan”. Dialog kalender menampilkan saran, kapasitas, pemilihan otomatis dan dua jenis tanggal sebelum daftar catatan. | Pembuatan rencana sederhana memerlukan pencarian dan gulir. Tanggal masuk mudah tertukar dengan tanggal angkut. | 33A–B |
| A7 | **Teramati + kode.** Koordinator dan Supervisor melihat pilihan bulan di header dan di bagian ringkasan. Tanggal berformat “December 2026”, “Desember 2026” dan “2026-12-29” muncul pada konteks serupa. Jadwal harian memakai hari operasional, sedangkan laporan memakai periode pilihan. | Pengguna dapat mengira perubahan bulan ikut mengubah tugas hari ini. | 34A, 35A |
| A8 | **Teramati + kode.** Tugas yang sama muncul di “Perlu ditinjau” dan “Prioritas B3”. Saat penugasan aktif, daftar petugas mendahului keputusan. [Controller B3](../app/Http/Controllers/WasteManagement/WasteRecordsController.php) mengarahkan keputusan ke daftar pemeriksaan umum. | Supervisor kehilangan posisi setelah memeriksa satu catatan atau membaca ulang pekerjaan yang sama. | 34A–B |
| A9 | **Teramati + kode.** Di [Tim](../resources/js/pages/waste-management/Team.vue), tiga kartu statistik mendahului pencarian. Pada 390 piksel, tombol reset anggota pertama berada di tepi bawah layar. [Kesiapan](../resources/js/pages/waste-management/Readiness.vue) menampilkan beberapa tautan referensi sekaligus untuk satu masalah. | Pengelola perlu mencari lagi tindakan yang tepat setelah mengetahui penyebabnya. | 35B |

## Tahap 31 · Selaraskan tindakan, identitas dan angka

**P0 · Kerjakan sebelum menata ulang beranda.** Mulai dengan tes reproduksi pada izin standar dan izin kustom. Gunakan dua organisasi sintetis. Jangan memperbaiki tombol dengan memberi izin tambahan.

### 31A · Hak membuat dan mengubah rencana

- [ ] Dari server kirim kemampuan membuat rencana berdasarkan izin, organisasi aktif dan ketersediaan modul. Gunakan hasil yang sama untuk tombol kalender, dialog, tautan dari catatan dan pembukaan otomatis dari parameter URL.
- [ ] Pisahkan kemampuan meminta perubahan tanggal, menyetujui perubahan, dan mencatat realisasi. Periksa [PlanCalendar](../resources/js/components/waste-management/PlanCalendar.vue), [detail rencana](../resources/js/pages/waste-management/hauling-plans/Show.vue) dan [controller](../app/Http/Controllers/WasteManagement/WasteHaulingPlansController.php). Gunakan aturan pemilik, status dan sisa dari server.
- [ ] Untuk Operator tanpa hak perencanaan, tampilkan “Jadwal angkut” dan tindakan realisasi yang sah. Saat kosong gunakan “Belum ada jadwal yang bisa diangkut hari ini” dan tautan kalender jika berizin.

**Lulus bila** Operator tanpa izin kelola tidak dapat membuka dialog dari klik atau URL dan permintaan langsung tetap ditolak. Koordinator berizin bisa membuat rencana. Supervisor berizin tetap bisa merencanakan dan tidak bisa menyetujui pengajuan sendiri. Ulangi saat modul mati dan izin dicabut setelah halaman terbuka.

### 31B · Satu format identitas jadwal

- [ ] Pakai komponen ringkas yang sama pada beranda, kalender, daftar petugas dan pemilihan rencana di formulir realisasi. Urutan informasi adalah nomor catatan dan jenis, sumber dan tanggal, lalu sisa beserta satuan.
- [ ] Untuk beberapa rencana dari catatan yang sama, tambahkan pembeda yang tersedia seperti nomor kelompok dan kuantitas rencana. Jika masih identik, sediakan referensi rencana pendek yang stabil dan unik dalam organisasi. ID lengkap tetap dipakai untuk navigasi.
- [ ] Tampilkan “Menunggu pemeriksaan” terpisah dari jumlah disetujui. Jika seluruh sisa sedang diperiksa, hilangkan aksi realisasi. Gunakan nama aksesibel seperti “Buka jadwal WR-018, Bengkel”.

**Lulus bila** dua jadwal tanggal sama dan sisa 90 L dapat dibedakan tanpa membuka detail. Setelah realisasi sebagian, hanya baris terkait berubah. Saat saldo berubah di perangkat lain, tampilkan sisa terkini dan pertahankan input yang masih valid.

### 31C · Angka dan daftar bersumber dari aturan yang sama

- [ ] Definisikan per kelompok tugas siapa yang boleh melihat, status aktif, waktu masuk antrean dan filter. Hitung total sebelum membatasi cuplikan. Gunakan identitas gabungan modul, jenis tugas dan ID.
- [ ] Pisahkan “Perlu keputusan” dari “Perlu dipantau”. Untuk keputusan, tampilkan jumlah per modul dan urutkan pengajuan terlama dahulu dengan pembeda stabil. Untuk pemantauan, prioritaskan yang sudah terlambat lalu tenggat terdekat. Jangan tetapkan SLA tanpa kesepakatan.
- [ ] “Lihat semua (N)” membuka daftar lengkap berpaginasi dengan filter yang sama. Bila hanya membuka cuplikan lokal, gunakan “Tampilkan cuplikan lainnya”. Pertahankan organisasi, periode, filter, halaman dan posisi saat kembali.

**Lulus bila** delapan B3 dan dua FABA yang sama-sama layak ditinjau menghasilkan sepuluh keputusan untuk pemeriksa berizin. Kedua modul terlihat walau hanya empat baris ditampilkan. Setelah satu keputusan berhasil, total menjadi sembilan. Kegagalan memuat tidak mengubah total menjadi nol.

## Tahap 32 · Operator dapat memulai pekerjaan dari layar pertama

**P1 · Setelah 31A–B.** Gunakan [Dashboard](../resources/js/pages/Dashboard.vue), [DailyWorkQueue](../app/Services/DailyWorkQueue.php) dan [draf lapangan](../resources/js/composables/useFieldDraft.ts).

### 32A · Beranda hari ini

```text
Unit Operasi · Rabu, 30 Desember
[Catat B3]   [Produksi FABA]   [Pemanfaatan]
Jadwal angkut (3)                  2 terlambat
WR-018 · Oli bekas · Bengkel         Sisa 90 L
[Catat realisasi]                 [Semua jadwal]
Perlu diperbaiki (8)              [Lihat semua]
Menunggu pemeriksaan (2)     Perlu bantuan (1)
```

- [ ] Tampilkan pintasan transaksi sesuai izin. Pada ponsel sempit gunakan dua baris bila label panjang. Pertahankan tombol sentuh yang cukup besar.
- [ ] Letakkan ringkasan jadwal dan revisi sebelum daftar panjang. Tampilkan satu pekerjaan mendesak per kelompok dan perluas sesuai pilihan. Bila jadwal kosong, prioritaskan revisi. Jangan sembunyikan jumlah bantuan.
- [ ] Jika shift aktif, tampilkan “Ambil tugas”, “Terima tugas” atau “Catat realisasi” sesuai keadaan. Jika petugas lain memegang tugas, tampilkan nama dan status. Saat koneksi hilang, muat ulang status sebelum menawarkan pengulangan.

**Lulus bila** pada 390 × 844 dengan delapan revisi dan tiga jadwal, pintasan berizin dan kedua jumlah terlihat tanpa gulir. Seluruh revisi terbuka dalam satu ketukan dan formulir revisi tertentu maksimal dua ketukan dari beranda.

### 32B · Bedakan draf dari pengajuan

- [ ] Setelah simpan, tampilkan “Draf WR-021 tersimpan. Belum diajukan.” dan tindakan utama “Ajukan untuk diperiksa”. Setelah server mengonfirmasi, ubah menjadi “Menunggu pemeriksaan” disertai nomor dan jam.
- [ ] Tunjukkan masalah lokasi atau referensi di dekat isian. Saat lokasi wajib ditolak, sediakan “Coba ambil lokasi lagi”. Saat sumber opsional kosong, pengguna tetap bisa melanjutkan. Hindari penghapusan draf saat pilihan dimuat ulang.
- [ ] Pada revisi, tampilkan alasan pemeriksa di atas formulir. Sediakan “Simpan draf” dan “Ajukan ulang” sesuai aturan. Setelah sukses, kembali ke antrean yang memulai tindakan dan fokuskan pekerjaan berikutnya.

**Lulus bila** draf belum masuk jumlah menunggu, pengajuan ulang hanya menghasilkan satu transaksi, dan kegagalan jaringan tidak mengosongkan formulir. Uji ganti akun pada tablet yang sama.

## Tahap 33 · Koordinator merencanakan angkut dari kalender

**P1 · Setelah 31A–B.** Pertahankan Agenda sebagai tampilan awal ponsel dan Bulan di tablet. Gunakan [halaman perencanaan](../resources/js/pages/waste-management/hauling-plans/Index.vue) yang sudah ada.

### 33A · Jalur singkat menuju tanggal kerja

- [ ] Tampilkan “Periksa catatan B3” dan “Buka kalender” sebagai tindakan utama. Pindahkan analisis dan data master ke tautan sekunder. Bila sumber atau jenis perlu diperbaiki, tampilkan masalah yang relevan.
- [ ] Ketuk tanggal untuk membuka daftar hari itu dan tombol “Buat rencana · 30 Des”. Pada hari kosong tetap tampilkan tombol. Sediakan tombol ubah jadwal sebagai alternatif seret dan lepas.
- [ ] Saat masuk dari catatan, isi pilihan catatan dan tampilkan saldo. Saat masuk dari kalender, gunakan tanggal terpilih. Jika ada draf dari tanggal berbeda, minta pilihan “Lanjutkan draf” atau “Mulai baru”.

**Lulus bila** dari beranda, Koordinator dapat membuka formulir untuk tanggal tertentu dalam maksimal tiga ketukan pada bulan berjalan. Menutup detail mengembalikan tanggal dan tampilan kalender semula.

### 33B · Ringkas formulir pemilihan catatan

| Langkah | Isi utama | Keadaan yang harus ditangani |
|---|---|---|
| 1. Pilih catatan | Tanggal angkut, pencarian nomor atau jenis, sumber, sisa, batas simpan | Filter “Tanggal limbah masuk” dilipat. Tampilkan pembeda ketika pencarian kosong, saldo habis atau akses berubah. |
| 2. Tentukan jumlah | Jumlah per catatan, sisa setelah alokasi, total per satuan | Tampilkan kapasitas kendaraan dan pemilihan otomatis sebagai pilihan lanjutan setelah jenis dan satuan diketahui. Pertahankan batas jumlah catatan yang berlaku. |
| 3. Tinjau dan ajukan | Tanggal, catatan, sumber, jumlah dan peringatan relevan | Tampilkan alasan jika tombol nonaktif. Setelah berhasil buka kembali hari yang dipilih dan tandai “Menunggu persetujuan”. |

- [ ] Gunakan satu alur dengan ringkasan bawah tetap terlihat. Pastikan kolom terakhir dapat digulir di atas tombol saat papan ketik terbuka.
- [ ] Tampilkan rekomendasi tanggal hanya jika berbeda dari pilihan pengguna dan jelaskan alasannya. Jangan ganti pilihan manual tanpa konfirmasi. Gunakan kembali perlindungan pengiriman ganda.

**Lulus bila** satu catatan bisa diajukan tanpa membuka pengaturan kapasitas. Pengguna dapat meninjau beberapa catatan, kembali mengubah jumlah tanpa kehilangan pilihan, dan tidak dapat menggabungkan kg dengan L dalam satu alokasi.

## Tahap 34 · Supervisor memeriksa keputusan tanpa kehilangan konteks

**P1 · Setelah 31B–C.** Terapkan juga pada pemeriksaan B3 oleh Koordinator sesuai izin.

### 34A · Dahulukan keputusan

- [ ] Letakkan antrean keputusan sebelum penugasan dan grafik. Ringkas petugas menjadi “Belum diambil (N)” dan “Menunggu serah terima (N)” bila fitur aktif. Buka daftar hanya saat diminta.
- [ ] Gunakan satu pemilih periode untuk laporan. Beri label “Tugas aktif hari ini” pada jadwal serta “Laporan Desember 2026” pada analisis. Periksa [header](../resources/js/components/AppSidebarHeader.vue) dan kontrol lokal pada Dashboard sebelum menghapus duplikasi.
- [ ] Tampilkan satu kartu per keputusan dengan nomor, jenis, pembuat, jumlah dan satuan, umur pengajuan, serta aksi “Tinjau”. Tampilkan “Waktu pengajuan belum tercatat” jika waktunya kosong.

**Lulus bila** keputusan pertama dan jumlah lintas modul terlihat pada layar awal tablet meskipun ada banyak jadwal. Mengubah bulan laporan tidak menyamarkan pekerjaan aktif atau mengulang kartu keputusan yang sama.

### 34B · Tinjau, putuskan, lanjutkan

- [ ] Pada detail, ringkas informasi kunci dan bukti di atas riwayat panjang. Untuk angkut, bandingkan rencana, realisasi disetujui, jumlah menunggu dan sisa. Untuk FABA, tampilkan material, periode dan status kunci.
- [ ] Gunakan tombol terpisah “Setujui” dan “Tolak dan minta perbaikan”. Pertahankan alasan wajib sesuai validasi. Pratinjau keputusan harus menyebut nomor dan jumlah. Hindari persetujuan massal tanpa pemeriksaan.
- [ ] Setelah sukses, sediakan “Tinjau berikutnya” dan “Kembali ke antrean”. Validasi ulang hak akses, status terbaru dan larangan menyetujui pekerjaan sendiri. Bila sudah diproses pihak lain, tampilkan hasil terkini dan muat ulang antrean.

**Lulus bila** pemeriksa dapat menyelesaikan tiga keputusan berurutan tanpa memilih ulang filter. Dua pemeriksa membuka transaksi sama hanya menghasilkan satu keputusan sah. Koordinator tidak mendapat aksi persetujuan angkut atau FABA dari perubahan ini.

## Tahap 35 · Konsistensi dan validasi lapangan

**P2 untuk perapian visual. Pengujian akses dan alur wajib pada setiap tiket.**

### 35A · Bahasa dan interaksi

| Saat ini | Usulan | Penggunaan |
|---|---|---|
| December 2026 / 2026-12-29 | Desember 2026 / 29 Des 2026 | Teks tampilan memakai lokal Indonesia dan zona waktu operasional. Format API tetap. |
| Batch | Catatan limbah | Untuk pemilihan catatan. Pertahankan istilah kelompok rencana bila maknanya berbeda. |
| Dapat dikirim reset | Bisa dibantu reset kata sandi | Ringkasan Tim |
| Konfirmasi | Serahkan tugas / Terima tugas / Tetapkan petugas | Sesuaikan dengan tindakan yang benar-benar akan dijalankan. |
| Tidak ada tugas dalam antrean ini | Tidak ada keputusan tertunda / Tidak ada hasil untuk filter ini | Bedakan antrean kosong, filter kosong, gagal memuat dan akses berakhir. |

- [ ] Gunakan target sentuh minimal 44 × 44 piksel dan jarak sekitar 8 piksel sebagai sasaran desain. Uji fokus keyboard, label tombol berulang, kontras terang dan gelap, pembesaran 200%, serta teks panjang. Jangan menyampaikan status hanya lewat warna.
- [ ] Pastikan halaman tidak mengulang judul, organisasi, petunjuk atau filter tanpa fungsi berbeda. Pesan gagal menyebut apa yang tersimpan dan tindakan berikutnya. Jangan tampilkan UUID, nama izin atau catatan teknis kepada pengguna.

### 35B · Tim dan kesiapan organisasi

- [ ] Letakkan pencarian anggota di atas statistik. Ringkas angka menjadi satu baris adaptif. Tampilkan nama, peran, email tersamar dan tombol dalam kartu yang sama.
- [ ] Untuk setiap masalah kesiapan, arahkan langsung ke referensi terkait dan tampilkan organisasi aktif. Bedakan “Menghambat transaksi”, “Opsional” dan “Hubungi Admin”. Jika periode terkunci, tampilkan periode dan jalur tindak lanjut yang diizinkan.
- [ ] Pertahankan pemeriksaan ulang izin reset saat konfirmasi. Sembunyikan akses pengelolaan dari Operator. Pergantian organisasi harus mengosongkan pencarian, hasil dan dialog dari organisasi sebelumnya.

**Lulus bila** pengelola dapat mencari anggota tanpa melewati tiga kartu statistik, menemukan referensi penyebab masalah dalam satu ketukan, dan tidak dapat mengirim reset setelah peran target berubah.

### 35C · Uji penerimaan dan bukti

Gunakan dua Operator, dua Koordinator dan satu Supervisor pada data uji. Ukur baseline sebelum implementasi dan ulangi dengan data setara sesudahnya. Catat waktu, ketukan, salah pilih, bantuan, hasil dan komentar per tugas. Target berikut merupakan usulan penerimaan, belum menjadi hasil pengukuran.

| Skenario | Target | Bukti otomatis yang perlu diperluas |
|---|---|---|
| Operator membuka jadwal dari URL, lalu memilih satu dari dua jadwal serupa | Tidak ada tombol buat tanpa izin, tidak salah pilih, sisa hanya berubah pada jadwal tujuan | [DailyWorkTest](../tests/Feature/WasteManagement/DailyWorkTest.php), [HaulingPlanTest](../tests/Feature/WasteManagement/HaulingPlanTest.php) |
| Operator memperbaiki catatan di antara delapan revisi, kemudian koneksi terputus | Formulir maksimal dua ketukan, isian bertahan, satu pengajuan sah | [Dashboard workflow](../tests/Unit/dashboard-workflow.test.mjs) dan uji browser dengan gangguan jaringan |
| Koordinator membuat rencana satu dan beberapa catatan, lalu mengganti tanggal | Tanggal dan jumlah terjaga, tidak ada alokasi berlebih | [Hauling plan UI](../tests/Unit/hauling-plan-ui.test.mjs) dan uji browser kalender |
| Supervisor meninjau B3, angkut dan FABA dengan satu pengajuan diproses pemeriksa lain | Tidak ada keputusan ganda, total dan filter tetap cocok | [OperationalInsightsTest](../tests/Feature/WasteManagement/OperationalInsightsTest.php) dan tes keputusan per modul |
| Pengelola memperbaiki sumber nonaktif dan membantu reset akun | Jalur perbaikan tepat, tidak ada nama atau tindakan lintas organisasi | [Master organisasi](../tests/Feature/MdMasterOrganizationTest.php), [Reset tim](../tests/Feature/Ak03TeamPasswordResetTest.php) |

**Urutan serah terima developer**

1. Buat tes reproduksi 31A–C. Simpan gambar awal dengan data sintetis. Tandai peran, izin, organisasi dan status fitur.
2. Selesaikan tahap 31. Kerjakan tahap 32–34 sesuai dependensi. Untuk tiap tiket, buktikan alur sah, akses langsung yang ditolak, keadaan kosong dan pemulihan setelah gagal.
3. Uji 390 × 844, 768 × 1024, 1024 × 768 dan 1440 × 900. Periksa papan ketik nyata, rotasi tablet, mode gelap, fokus setelah dialog ditutup dan tombol Kembali setelah pergantian akun.
4. Lampirkan gambar sesudah, hasil tes, dampak API dan catatan peserta. Jalankan suite pada `was_pro_test`, pemeriksaan frontend, build dan CI commit terkait. Tunda integrasi jika ada akses lintas organisasi, perubahan saldo keliru, pekerjaan hilang atau keputusan ganda.
5. Mintakan keputusan pemilik proses untuk kebijakan shift, SLA dan persetujuan produksi secara terpisah. Rencana ini tidak mengaktifkan fitur atau menjadwalkan deployment.
