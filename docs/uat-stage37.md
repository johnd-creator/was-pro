# UAT WASPRO tahap 37
Status sementara — belum disetujui untuk tahap berikutnya.

## Lingkungan
Gunakan deployment QA terisolasi dengan URL, database, session cookie, penyimpanan berkas, cache, antrean dan email penampung tersendiri. Jangan gunakan akun, berkas atau database produksi.
Fixture otomatis tersedia pada tests/Support/SyntheticOrganizations.php. Fixture menyediakan Unit Alpha A dan Unit Beta B, Operator, Koordinator, Supervisor, Admin dan Super Admin. Jalankan hanya melalui pengujian yang memverifikasi database *_test dengan marker waspro-disposable-tests.
Fixture tes bersifat sementara. Fixture ini bukan deployment QA interaktif yang dapat dipakai pengguna untuk UAT manual.
Catat URL QA, commit, perangkat, tanggal, penguji dan ID bukti sebelum menjalankan checklist. Akun manual harus dibuat pada QA dengan sandi unik, bukan sandi produksi.

## Checklist perangkat dan pengguna asli
Semua kotak di bawah belum dijalankan oleh pengguna. Uji Android Chrome dan iOS Safari, portrait dan landscape, keyboard virtual serta keyboard eksternal jika tersedia. Ulangi pada lebar 320, 390, 768 dan 1440 px, tema terang dan gelap.
- [ ] Login benar, login salah, logout, tombol kembali setelah logout. Halaman terlindung tidak membuka data.
- [ ] Kedaluwarsa sesi pada form yang belum disimpan. Respons 401/419 menampilkan pemulihan tanpa mengirim ulang transaksi. Uji juga redirect login 302 dan CSRF kedaluwarsa.
- [ ] Masuk di tab baru dengan identitas yang sama. Pastikan tab lama tidak mengirim ulang otomatis. Bila identitas berbeda, jangan memulihkan draft pengguna sebelumnya.
- [ ] Super Admin membuka organisasi A dan B pada dua tab. Muat ulang, ganti organisasi dan gunakan back/forward. Catatan, kalender, ekspor, jumlah dan draft tetap sesuai organisasi yang ditampilkan.
- [ ] Empat role organisasi gagal membuka ID organisasi lain melalui URL, body dan query palsu.
- [ ] Operator mencatat B3 dan produksi/pemanfaatan FABA, mengirim pemeriksaan dan melihat status.
- [ ] Koordinator mengoreksi dengan alasan, Operator memperbaiki, Supervisor memutuskan sesuai urutan yang berlaku. Status dan pelaku tercatat.
- [ ] Buat rencana pengangkutan, realisasi parsial dan penuh, koreksi serta approval. Cocokkan sisa stok, neraca, satuan dan periode.
- [ ] Admin melihat cakupan organisasinya. Super Admin melihat administrasi global dan cakupan unit yang dipilih. Uji penolakan URL dan tombol terlarang.
- [ ] Putus koneksi sebelum baca, sebelum simpan dan sesudah server menerima simpan. Coba lagi hanya untuk baca. Periksa daftar dan riwayat sebelum mengirim ulang simpan.
- [ ] Klik ganda, Enter berulang dan dua tab bersamaan. Catat jumlah transaksi sebenarnya. Penguncian UI satu tab bukan jaminan idempotensi lintas tab.
- [ ] Simulasikan validasi, 403, 404, 419, 429 dan 500. Isian tetap ada selama halaman tidak diganti. Pastikan kosong berbeda dari nol.
- [ ] Keyboard Tab, Shift+Tab, Enter, Space dan Escape bekerja. Fokus terlihat dan kembali masuk akal setelah notifikasi ditutup.
- [ ] TalkBack Android dan VoiceOver iOS membaca label, isian salah dan pesan loading. Uji dialog tanpa fokus terjebak di luar dialog.
- [ ] Zoom teks 200%, kontras teks minimal 4,5:1 untuk teks biasa serta 3:1 untuk teks besar dan kontrol. Verifikasi warna status tidak menjadi satu-satunya pembeda.
- [ ] Notifikasi tidak menutupi header pada 320 px. Tombol dan pesan masih dapat diakses saat keyboard virtual terbuka.
- [ ] Reduced motion tidak menjalankan animasi berlebihan.

## Bukti dan penilaian
Untuk setiap kasus simpan hasil PASS, FAIL atau BLOCKED, commit, role, organisasi, langkah, hasil harapan, hasil aktual dan screenshot/video yang sudah disamarkan. Jangan menandai kotak hanya berdasarkan pemeriksaan source code.
Persetujuan UAT membutuhkan nol temuan P0/P1 terbuka, seluruh alur utama lulus dan persetujuan pemilik. Perangkat atau layanan yang tidak tersedia diberi BLOCKED, bukan PASS.

## Tahap 38–40
Rencana final menunggu UAT lulus dan naskah implementation plan awal yang dapat diverifikasi. Jangan mengasumsikan penomoran atau mengganti scope awal. Tidak ada implementasi tahap baru yang disetujui dalam dokumen ini.
