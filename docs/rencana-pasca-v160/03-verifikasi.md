# Tahap 30 | Uji penerimaan dan serah terima

[Indeks](README.md) · [Operasi](01-operasi.md) · [Organisasi dan analisis](02-organisasi-dan-analisis.md)

Tabel berikut adalah kriteria penerimaan. Lihat [hasil implementasi](#hasil-implementasi-v170) untuk membedakan pengujian otomatis, simulasi dan pekerjaan lapangan. Terapkan pada lingkungan uji terisolasi. Ikuti [alur repositori](../development-workflow.md). Jangan memakai data produksi untuk simulasi.

## Persiapan

Gunakan [fixture dua organisasi](../../tests/Support/SyntheticOrganizations.php). Di masing-masing unit siapkan dua Operator, Koordinator dan Supervisor. Tambahkan satu Admin dan Super Admin untuk pengujian administrasi. Tetapkan jam dan zona waktu uji. Pakai nomor catatan serta jumlah serupa untuk membuktikan pemisahan data.

| ID | Tindakan | Bukti yang harus ada |
|---|---|---|
| U01 · 26A | Buat delapan revisi sendiri dan dua milik rekan. Ajukan ulang satu | Total 8 → 7, lima cuplikan, daftar lengkap sesuai jumlah, tanpa data rekan |
| U02 · 26B | Kembalikan B3, produksi, pemanfaatan dan realisasi angkut. Kunci salah satu periode | Alasan dan tujuan perbaikan tepat. Pekerjaan terkunci tidak menawarkan edit |
| U03 · 26B | Putus jaringan setelah klik Ajukan, sambungkan dan ulangi | Isian pulih dan tidak ada duplikasi transaksi atau keputusan |
| U04 · 27A | Dua rencana memiliki tanggal dan sisa sama. Lakukan realisasi parsial pada salah satunya | Identitas terlihat sebelum klik, hanya sisa rencana yang dipilih berubah |
| U05 · 27A | Bandingkan jadwal tepat sebelum dan sesudah tengah malam zona operasional di web dan API | Tanggal dan jumlah terlambat konsisten |
| U06 · 27B | Dua Operator mengambil tugas bersamaan lalu serah terima. Nonaktifkan pembuat awal | Aturan yang disetujui berlaku. Tidak ada klaim ganda, riwayat tetap lengkap, tugas terbuka bisa ditemukan Supervisor |
| U07 · 28A | Nonaktifkan sumber terakhir, lalu aktifkan kembali dan muat ulang formulir | Kesiapan B3 mengikuti pilihan nyata. Draf bertahan dan FABA tidak ikut terkunci |
| U08 · 28A | Coba paket pada tenant kosong, konflik kode, induk tidak aktif dan tabel pemetaan belum siap | Tidak ada data lokal tertimpa, perubahan parsial, aktivasi otomatis atau perubahan tenant lain |
| U09 · 28B | Cari nama serupa di A dan B, ganti peran target sebelum konfirmasi reset | Pagination dan jumlah tetap lokal. Permintaan tak berizin ditolak tanpa email |
| U10 · 28B | Bandingkan beban sebelum dan sesudah dengan halaman aktif berukuran sama | Lampirkan kueri, ukuran respons, waktu median dan persentil ke-95. Jelaskan selisih |
| U11 · 29A | Uji empat rencana, tiga tepat waktu. Bandingkan ringkasan, daftar dan ekspor berizin | 75% dan empat baris sumber. Filter kembali utuh. Operator tidak bisa mengunduh |
| U12 · 29B | Uji kapasitas kosong, stok melebihi batas, laju negatif, laju positif dan data minim | Satuan terpisah, tanpa estimasi palsu dan tanpa notifikasi ganda |
| U13 · Semua | Ulangi akses melalui URL langsung dan API dengan akun B, peran nonaktif serta akun tanpa organisasi | Tidak ada nama, berkas, angka agregat atau perubahan di luar lingkup |
| U14 · Semua | Ganti akun di tablet yang sama, lalu tekan Kembali dan buka tautan notifikasi lama | Data dan draf akun sebelumnya tidak tampil. Tujuan yang tidak dapat dibuka memberi jalur kembali |

## Rujukan pengujian untuk developer

- Perluas [uji cakupan](../../tests/Feature/Ak02SupervisionScopeTest.php), [reset tim](../../tests/Feature/Ak03TeamPasswordResetTest.php), [master](../../tests/Feature/MdMasterOrganizationTest.php), [rencana angkut](../../tests/Feature/WasteManagement/HaulingPlanTest.php) dan [interaksi beranda](../../tests/Unit/dashboard-workflow.test.mjs).
- Jalankan pengujian terfokus tiap tiket. Verifikasi akses ditolak dan alur sah tetap bekerja. Tambahkan pengujian interaksi yang benar-benar menekan tombol atau memanggil API.
- Sebelum integrasi, jalankan suite PHP lengkap pada database khusus `was_pro_test` yang ditandai aman, tes frontend, lint, format, TypeScript dan build. Periksa CI pada commit yang dikirim.

## Uji kemudahan penggunaan

Sebelum perubahan, minta dua Operator, dua Koordinator dan satu Supervisor menyelesaikan tugas sesuai peran. Ulangi setelah perubahan dengan skenario setara tanpa menunjukkan posisi tombol. Catat waktu, ketukan, kesalahan, bantuan dan komentar per peserta. Pisahkan hasil peserta dari simulasi browser.

| Tugas | Target usulan |
|---|---|
| Menemukan seluruh revisi | Satu ketukan dari beranda |
| Membuka formulir perbaikan yang tepat | Maksimal dua ketukan dari beranda |
| Memilih jadwal pada dua rencana serupa | Tidak ada salah pilih |
| Menemukan penyebab master belum siap | Pengelola bisa membuka referensi yang perlu diperbaiki tanpa bantuan |
| Menelusuri angka dashboard | Jumlah pada daftar selalu cocok dengan indikator |

Uji pada 390 × 844, 768 × 1024, 1024 × 768 dan 1440 × 900. Periksa keyboard virtual, fokus, pembesaran 200%, mode gelap, nama panjang dan keadaan kosong/gagal. Ambil gambar sebelum dan sesudah untuk skenario yang sama. Hindari nama dan alamat email asli.

## Format bukti per tiket

- [ ] ID tiket, commit, peran, perangkat dan data uji.
- [ ] Kondisi awal, hasil yang diharapkan, hasil aktual dan bukti visual.
- [ ] Pengujian otomatis, dampak mobile dan pemeriksaan lintas organisasi.
- [ ] Perubahan skema atau izin jika ada, cara pemulihan, risiko tersisa dan reviewer.
- [ ] Keputusan terpisah untuk produksi. Kelulusan tes tidak mengaktifkan perubahan pada tenant.

Tunda integrasi bila saldo berbeda, pekerjaan hilang, data lintas organisasi muncul atau aktivitas ganda tercatat. Simpan bukti minimal, buat tes reproduksi dan perbaiki sumber masalah sebelum uji ulang.

## Hasil implementasi v1.7.0

Acuan awal `4bc1c96`. Data uji sintetis di PostgreSQL `was_pro_test`. Tidak ada perubahan izin global, migrasi tenant produksi, distribusi Android atau aktivasi fitur shift. Nomor versi aplikasi diambil dari `VERSION`.

| Kasus | Implementasi dan bukti | Batas verifikasi |
|---|---|---|
| U01–02 | [DailyWorkTest](../../tests/Feature/WasteManagement/DailyWorkTest.php) memeriksa delapan revisi, cuplikan lima baris, kepemilikan, pengajuan ulang dan produksi terkunci. | Realisasi ditolak hanya memiliki halaman detail sehingga masuk **Perlu bantuan**. |
| U03 | Tes pengulangan transaksi di [HaulingPlanTest](../../tests/Feature/WasteManagement/HaulingPlanTest.php) dan validasi status saat pengajuan ulang. | Belum ada simulasi putus jaringan fisik saat pengiriman di tablet. |
| U04–06 | Jadwal menggunakan tanggal operasional. Petugas lama tetap bertanggung jawab sampai penerima mengonfirmasi. Uji versi kedaluwarsa, serah terima, penolakan petugas lain, perpindahan peran pembuat dan hitungan sisa. | Dua proses PHP mengirim klaim API serentak dan hanya satu berhasil. Uji dua perangkat fisik masih diperlukan. |
| U07–08 | [MdMasterOrganizationTest](../../tests/Feature/MdMasterOrganizationTest.php) memeriksa sumber aktif, pengaruh ke unit lain dan konflik paket awal. | Kesiapan adalah panduan. Sumber, peruntukan dan dokumen mitra tidak menjadi syarat baru. Cek periode FABA memakai bulan berjalan. |
| U09–10 | [Ak03TeamPasswordResetTest](../../tests/Feature/Ak03TeamPasswordResetTest.php) dan [DirectoryLoadTest](../../tests/Feature/DirectoryLoadTest.php) menguji pencarian lokal, pergantian akun dan biaya kueri. | Pengukuran lokal memakai data sintetis. |
| U11–12 | [OperationalInsightsTest](../../tests/Feature/WasteManagement/OperationalInsightsTest.php) mencocokkan rasio, daftar, CSV, izin dan skenario kapasitas. | Belum menetapkan SLA, kategori alasan baru atau peringatan otomatis. |
| U13–14 | Middleware mengenkripsi riwayat halaman pengguna dan meminta penghapusan kunci saat akun berubah. Draf lapangan tetap terikat akun dan unit. | Perlu verifikasi tombol Kembali, perangkat bersama dan notifikasi lama di perangkat nyata. |

### Perbandingan beban halaman pertama

Satu permintaan pemanasan dan sepuluh pengukuran per ukuran. Median memakai dua nilai tengah. P95 memakai peringkat terdekat ke atas, yaitu nilai maksimum dari sepuluh pengukuran. Durasi dalam milidetik dan ukuran respons HTML sebelum kompresi. Pengujian menggunakan Laravel tanpa Vite. Satu tenant dibuat lengkap, sisanya memakai salinan kosong struktur tabel terkait agar tidak melampaui batas penguncian PostgreSQL. Angka ini tidak memprediksi latensi produksi.

| Halaman | Jumlah | Kueri awal → akhir | Byte awal → akhir | Median awal → akhir | P95 awal → akhir |
|---|---:|---:|---:|---:|---:|
| Organisasi | 1 | 18 → 9 | 6.502 → 6.963 | 26,16 → 21,40 | 27,32 → 23,32 |
| Organisasi | 10 | 144 → 36 | 19.033 → 22.304 | 172,78 → 157,64 | 180,82 → 166,82 |
| Organisasi | 50 | 704 → 36 | 74.966 → 28.021 | 794,30 → 164,13 | 845,33 → 171,73 |
| Tim | 10 | 63 → 58 | 8.907 → 9.181 | 44,47 → 37,50 | 48,15 → 39,73 |
| Tim | 100 | 153 → 58 | 42.932 → 12.831 | 123,83 → 39,92 | 157,80 → 44,33 |
| Tim | 1.000 | 1.053 → 58 | 382.824 → 12.841 | 769,90 → 63,46 | 793,32 → 69,37 |

Batas halaman adalah 10 organisasi atau 20 anggota. Keterangan kesiapan proses dan metadata filter menambah ukuran respons kecil. Pada daftar besar, hanya halaman aktif yang memuat rincian. Izin reset diperiksa lagi setelah baris tujuan dikunci.

### Kontrak aplikasi

- Ringkasan operasi mobile versi 1 mempertahankan bidang lama. `work_queue` bernilai null untuk peran di luar Operator. Operator mendapat `counts` untuk `revision`, `waiting`, `help` serta `items`, `group`, `page`, `pages` dan penanda cuplikan `preview`. Daftar kosong memakai angka nol dan larik kosong. Tanpa parameter, tampil maksimal lima revisi. Parameter `queue` dan `queue_page` mengembalikan hingga 20 baris. B3 memakai keputusan audit terakhir atau waktu pembaruan bila keputusan lama tidak tersedia. FABA memakai waktu penolakan, pengajuan atau pembaruan.
- `daily_plans` menambahkan nomor, jenis, sumber, disetujui, menunggu dan klaim. `handover` bernilai null bila tidak berlaku. Jalur `POST /api/v1/workday/{plan}/handover` menerima `action`, `version` dan, sesuai tindakan, `recipient` serta `reason`. Gunakan versi 0 untuk klaim awal. Setelah koneksi terputus atau versi kedaluwarsa, baca ulang ringkasan sebelum mengulang. Rangkaian yang didukung adalah `claim`, `offer`, `accept`, pembatalan tawaran dengan `withdraw`, serta penetapan Supervisor dengan `assign`.
- `GET /api/v1/workday/insights` memakai tanggal `from` dan `to`, `unit`, `late`, `page` dan `export=1` untuk CSV berizin. Lingkup organisasi berasal dari sesi atau token. Hasil ketepatan memakai jadwal terakhir yang disetujui. Penutupan sebagian tetap masuk penyebut. Penilaian didasarkan pada tanggal angkut transaksi disetujui. Daftar terlambat hanya mencakup rencana dengan sisa yang dapat diangkut saat ini.
- Umur pemeriksaan B3 dihitung dari pengajuan terakhir yang masih menunggu dalam periode. Alasan tanpa kategori ditampilkan sebagai belum diklasifikasikan. Riwayat pengembalian menghitung perubahan dari menunggu menjadi ditolak. Teks bebas tidak diklasifikasikan otomatis.
- Proyeksi FABA memakai arus bersih 30 hari kalender, sekurangnya tujuh hari transaksi dan saldo periode berjalan. Saldo mencakup koreksi dan saldo awal. Laju mengecualikan keduanya. Laju per hari aktif hanya pembanding. Proyeksi menyebut jumlah hari menuju penuh jika persyaratan terpenuhi. Tidak ada pengiriman notifikasi baru.

### Aktivasi dan pemulihan

Fitur shift memerlukan persetujuan pemilik proses, dukungan klien mobile, fitur rencana aktif, migrasi tenant `2026_12_30_072458_create_hauling_plan_claims_table` dan `WASTE_PLAN_HANDOVER_ENABLED=true`. Bawaan tetap nonaktif. Konfigurasi ini berlaku untuk instalasi, sehingga jangan mengaktifkannya bila keputusan baru berlaku untuk sebagian organisasi. Sebelum migrasi, cadangkan dan uji pemulihan tenant di lingkungan terpisah. Saat perlu pemulihan, matikan flag, muat ulang konfigurasi lalu verifikasi jalur bersama. Pertahankan tabel klaim untuk audit. Jangan menghapus histori untuk mematikan fitur.

### Pemeriksaan tampilan

Chrome lokal dengan aset hasil build dan data sintetis pada 390 × 844, 768 × 1024, 1024 × 768 dan 1440 × 900. Pemeriksaan meliputi antrean, formulir serah terima, kesiapan, dialog Tim, paket awal, analisis dan penjelasan FABA. Gambar disimpan terpisah dari kode. Dalam simulasi Chrome, lebar dokumen sama dengan lebar layar pada 32 tampilan. Enam halaman diuji kembali dengan pembesaran CSS 200% pada lebar 768 dan 1440, termasuk pemeriksaan fokus awal dengan Tab. Bukti awal tersedia untuk sebagian halaman v1.6.0. Simulasi tidak menggantikan hasil dua Operator, dua Koordinator dan satu Supervisor. Belum ada persetujuan UAT lapangan.
