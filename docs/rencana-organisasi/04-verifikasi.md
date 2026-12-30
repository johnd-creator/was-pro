# 04 · Uji penerimaan dan aktivasi

[Indeks](README.md) · Gunakan matriks sebagai acuan selama implementasi. Semua skenario di bawah merupakan rencana uji.

## QA-01 · Pengujian otomatis per tiket

Gunakan Pest dengan fixture AK-01. Untuk setiap larangan, uji menu, URL langsung, API yang tersedia, isi respons dan ketiadaan perubahan data. Untuk pengguna login tanpa izin gunakan 403. Untuk objek di luar cakupan gunakan 404 melalui pencarian terlingkup. Uji nilai ID relasi yang ditolak validasi tanpa mengungkap pemiliknya.

| ID | Langkah | Hasil yang harus dibuktikan |
|---|---|---|
| T01 · AK-01 | Login A, akses B, ulangi A setelah exception, uji akun tanpa organisasi dan skema hilang | Tidak ada data silang atau fallback data operasional ke public |
| T02 · AK-02 | Operator A1 mencari catatan A2 dan B lewat daftar, detail, pencarian, lampiran dan aktivitas | Hanya milik A1 terlihat. Hitung dan pagination sesuai cakupan |
| T03 · AK-02 | Operator membuka laporan, CSV, XLSX, PDF, neraca, audit, pengguna, master, persetujuan dan koreksi | Tidak ada tautan, unduhan, mutasi atau data terbatas. Pengawas berizin tetap dapat bekerja |
| T04 · AK-02 | Bandingkan dashboard API, alerts, ringkasan operasi dan kandidat untuk Operator dan Supervisor | Agregat organisasi hanya bagi yang berhak. Klien lama yang didukung tetap dapat masuk |
| T05 · AK-02 | Koordinator A membuat rencana, Supervisor menyetujui, Operator A mengajukan realisasi parsial | Berhasil untuk pasangan sah. Tolak rencana belum disetujui, catatan lain, jumlah berlebih, klik ganda dan organisasi B |
| T06 · AK-03 | Koordinator mengirim reset ke Operator lalu Supervisor ke Koordinator di A | Tepat satu pemberitahuan ke email akun per permintaan yang diterima. Profil dan peran tidak berubah |
| T07 · AK-03 | Coba target B, diri sendiri, setara, atasan, Super Admin, akun nonaktif dan target yang baru dipindah | Ditolak sesuai matriks. Tidak ada email atau perubahan akun. Uji manipulasi ID dan alamat penerima |
| T08 · AK-03 | Gunakan notifikasi palsu pada tes, uji pembatasan kirim, tautan kedaluwarsa, pemakaian ulang dan satu reset sah | Sesi lama dan token API dicabut setelah reset sah. Audit tidak menyimpan rahasia. Uji juga pemulihan mandiri dan fungsi Admin lama |
| T09 · MD-01/02 | Buat A dan B dari paket sama. Ulang dua kali, coba dua proses bersamaan, simulasikan gagal di tengah | ID lokal independen, tanpa duplikasi, tanpa data setengah jadi. Konteks pulih |
| T10 · MD-02 | Pasang pada tenant lama dengan nama berbeda, kode bertabrakan dan entri nonaktif | Pratinjau sesuai hasil. Konflik ditunda, perubahan lokal utuh, saldo dan transaksi tidak berubah |
| T11 · MD-03 | Tambah, ubah dan nonaktifkan master di A. Buka riwayat, ekspor lama dan formulir baru di A dan B | Histori terjaga. Pilihan baru hanya yang aktif. B tidak terpengaruh. Operator tidak dapat menulis master |
| T12 · UX-01/02 | Operator mencatat B3, memperbaiki, mengajukan kembali, mengisi produksi dan pemanfaatan FABA | Tidak ada jalan buntu. Status benar, data sendiri, periode terkunci dipatuhi, percobaan ulang tidak menggandakan transaksi |
| T13 · UX-03 | Buat rencana dari kalender, tinjau, uji dua pemeriksa bersamaan, buka direktori tim | Tanggal tetap, satu keputusan berlaku, aksi tim mengikuti target |
| T14 · AK-02 | Bandingkan izin sebelum dan sesudah pembaruan, ulangi pembaruan lalu simulasi pemulihan | Tidak ada peran kustom tertimpa, tidak ada tambahan hak persetujuan, daftar perubahan sesuai persetujuan |

Mulai dari [provisioning](../../tests/Feature/Admin/OrganizationProvisioningTest.php), [hak global](../../tests/Feature/Admin/GlobalRoleBoundaryTest.php), [pengguna](../../tests/Feature/Admin/UsersTest.php), [Koordinator](../../tests/Feature/Admin/CoordinatorRoleTest.php), [pengangkutan](../../tests/Feature/WasteManagement/HaulingPlanTest.php), [patch mobile](../../tests/Feature/WasteManagement/MobilePatchTest.php) dan [kontrak API](../../tests/Feature/Api/MobileApiContractTest.php). Tambah tes baru jika skenario belum tercakup. Jangan menghapus tes lama untuk meloloskan perubahan.

Contoh menjalankan pemeriksaan setelah memastikan koneksi lokal benar-benar menuju database uji khusus yang ditandai aman untuk dikosongkan. Jangan gunakan database was_pro.

```powershell
$env:APP_ENV = 'testing'
$env:DB_DATABASE = 'was_pro_test'
$env:WASPRO_ALLOW_DESTRUCTIVE_TESTS = 'true'
php artisan test --compact tests/Feature/Admin tests/Feature/OrganizationContextTest.php
php artisan test --compact tests/Feature/WasteManagement/ActiveMasterValidationTest.php tests/Feature/WasteManagement/HaulingPlanTest.php tests/Feature/WasteManagement/MobilePatchTest.php tests/Feature/Api/MobileApiContractTest.php
npm.cmd run test:frontend
npm.cmd run types:check
npm.cmd run lint:check
npm.cmd run format:check
npm.cmd run build
```

Pastikan berkas tes baru ikut dalam perintah atau skrip frontend. Jalankan seluruh suite PHP dan verifikasi CI pada commit akhir sesuai [alur repositori](../development-workflow.md).

## QA-02 · Uji pemakaian di lapangan

Ambil pengukuran awal sebelum mengubah UI. Gunakan lima peserta yang mewakili Operator dan pengelola, dengan minimal satu orang tiap peran. Berikan tugas tanpa menunjukkan letak tombol. Ulangi dengan data setara setelah perubahan.

| Tugas | Sasaran awal yang perlu divalidasi |
|---|---|
| Operator membuka input B3 dari halaman awal | Satu ketukan |
| Operator menemukan catatan yang ditolak dan alasannya | Maksimal dua ketukan |
| Koordinator menambah sumber dan memulai rencana dari tanggal terpilih | Kedua fungsi ditemukan tanpa bantuan, tanggal tidak diketik ulang |
| Supervisor mengirim tautan reset ke akun yang tepat | Tidak ada salah sasaran atau aksi edit profil |
| Semua peran | Minimal 90% percobaan tugas selesai tanpa bantuan dan tidak ada akses di luar matriks |

Catat per percobaan peran, ukuran layar, tugas, waktu, jumlah ketukan, salah pilih, bantuan dan komentar. Bandingkan pada ponsel 390 px, tablet 768 × 1024 dan 1024 × 768, serta desktop 1440 px. Lampirkan bukti sebelum/sesudah untuk beranda, catatan, kalender, master, tim dan kondisi ditolak. Gunakan data fiktif.

## QA-03 · Aktivasi dan pemulihan

1. Reviewer memeriksa selisih izin, kompatibilitas web/mobile dan konflik master. Pastikan pemulihan email berfungsi di lingkungan uji. Simpan cadangan database yang mencakup public dan skema terkait serta verifikasi pemulihan di lingkungan terpisah sebelum perubahan produksi yang disetujui.
2. Uji pada dua organisasi nonproduksi dengan izin lama dan baru. Uji satu organisasi produksi hanya bila aktivasi benar-benar terisolasi. Perubahan pivot peran global berlaku untuk semua organisasi. Jangan mengubah pivot global untuk simulasi satu organisasi.
3. Siapkan izin dan kontrak baru, perbarui klien lalu aktifkan kebijakan server dan menu secara terkoordinasi. Periksa formulir harian, antrean, reset, 403 tak terduga, kegagalan email, pilihan kosong dan duplikasi. Catat versi aplikasi, paket dan waktu aktivasi.
4. Hentikan perluasan bila ada data lintas organisasi, reset salah target, perubahan histori atau alur harian terblokir. Matikan fungsi terdampak, pertahankan isolasi, batalkan tautan yang berisiko dan eskalasi ke reviewer. Kembalikan hanya perubahan izin yang aman berdasarkan catatan awal. Pertahankan data yang telah digunakan dan jangan menghapus skema. Rekonsiliasi per organisasi sebelum mencoba ulang.

**Bukti selesai tiap tiket** — daftar berkas, pengujian positif dan negatif, hasil aktual, tangkapan layar untuk perubahan visual, dampak terhadap mobile, cara pemulihan dan persetujuan reviewer.
