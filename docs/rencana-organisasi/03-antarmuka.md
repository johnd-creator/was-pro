# 03 · Antarmuka berdasarkan pekerjaan

[Indeks](README.md) · Gunakan kemampuan dari AK-02 dan AK-03 · [Uji penerimaan](04-verifikasi.md)

## UX-01 · Navigasi yang ringkas | P1

Gunakan [definisi navigasi](../../resources/js/lib/app-navigation.ts), [sidebar](../../resources/js/components/AppSidebar.vue), [header](../../resources/js/components/AppHeader.vue), [menu utama](../../resources/js/components/NavMain.vue) dan [panduan](../../resources/js/lib/application-guide.ts). Buat satu fungsi untuk menghasilkan daftar tujuan dari kemampuan server. Gunakan Wayfinder untuk tautan. Hilangkan kelompok kosong, pintasan duplikat dan panduan untuk aksi terlarang.

| Peran | Halaman awal | Navigasi utama yang diusulkan |
|---|---|---|
| Operator | Hari ini | Hari ini · Catatan saya · Jadwal angkut · FABA |
| Koordinator | Pekerjaan tim | Pekerjaan tim · B3 · FABA · Data master · Tim |
| Supervisor | Perlu ditinjau | Perlu ditinjau · B3 · FABA · Data master · Tim |

- [x] Gabungkan laporan dan analisis di dalam modul bagi yang berhak. Pertahankan akses melalui tautan lama yang sah. Letakkan profil, bantuan dan keluar di menu akun. Pertahankan versi di kiri bawah sidebar dan dalam menu akun layar kecil. → `app-navigation.ts` mengelompokkan dashboard/laporan/neraca di dalam modul B3 & FABA; `AppSidebar.vue` menaruh `Panduan`, `NavUser`, dan `AppVersion` di footer.
- [x] Tampilkan nama organisasi dan peran di header. Gunakan teks biasa jika hanya satu pilihan. Tampilkan “Administrasi”, “Vendor”, “Data master” dan “Rencana angkut” secara konsisten. Operator melihat “Jadwal angkut” karena ia menjalankan rencana. → `HandleInertiaRequests` membagikan `role_name`/`role_slug`; `AppSidebarHeader.vue` menampilkan `nama organisasi · peran` dan menyembunyikan pemilih periode di beranda Operator; label `Vendor`/`Administrasi` selaras.
- [x] Panggil ulang kemampuan setelah hak berubah, bersihkan cache saat akun berganti. Saat tautan lama ditolak, tampilkan “Akses Anda berubah” dan tombol “Kembali ke beranda”. Jangan memunculkan data halaman sebelumnya. → halaman `AccessChanged.vue` dirender pada respons Inertia 403 di `bootstrap/app.php`.

## UX-02 · Alur Operator | P1

Sketsa berikut menggunakan data contoh. Sesuaikan jumlah dengan data yang boleh dilihat pengguna.

```text
Unit A                                      Operator
Hari ini                             Senin, 21 Des
[ + Catat limbah B3 ]

Perlu diperbaiki                                  1
Oli bekas · 20 L                        [Perbaiki]
Alasan pemeriksa: Lengkapi sumber limbah.

Jadwal angkut                                     1
10.00 · Vendor A                  [Catat realisasi]

FABA                  [Input produksi] [Pemanfaatan]
```

- [x] Pada [beranda](../../resources/js/pages/Dashboard.vue), tampilkan satu tombol utama sesuai modul. Hilangkan filter periode, grafik, ringkasan manajemen dan pesan seperti “Ringkasan operasional siap” dari beranda Operator. Jika tidak ada tugas, tampilkan “Tidak ada tugas tertunda” dan pertahankan tombol input. Bedakan kondisi kosong dari gagal memuat. → tampilan **Hari ini** untuk `taskContext === 'operator'` ditambahkan di `Dashboard.vue` (diuji `dashboard-workflow.test.mjs`).
- [x] **Catatan B3** — buka [formulir](../../resources/js/components/waste-management/CreateWasteRecordForm.vue) langsung dari beranda. Isi tanggal lokal organisasi, jenis, sumber, jumlah dan satuan. Ikuti ketentuan bukti dan lokasi yang ada. Tampilkan kesalahan dekat isian. Bedakan “Simpan draf” dan “Ajukan”. Setelah pengajuan tampilkan status, pemeriksa berikutnya bila diketahui, dan “Lihat catatan”. Pertahankan isian saat jaringan gagal dan cegah pengiriman ganda. → pesan sumber kosong diperjelas menjadi `Pilihan belum tersedia. Hubungi Koordinator.`; form memakai `useForm` + `form.processing` untuk cegah double submit.
- [x] **Perbaikan** — buka catatan langsung dari alasan penolakan. Fokuskan isian terkait bila diketahui. Sediakan “Ajukan ulang” sesuai transisi yang diizinkan. Tampilkan progres dicatat → diajukan → disetujui → diangkut sebagian → selesai berdasarkan data aktual. Pisahkan status pemeriksaan dari sisa kuantitas. Draf atau pengajuan angkut belum berarti selesai. → `records/Edit.vue` menampilkan banner alasan penolakan dan aksi revisi sesuai `canRevise`.
- [x] **Pengangkutan** — Operator melihat daftar hari ini dan berikutnya, dengan tombol “Catat realisasi” hanya pada jadwal yang sah. Isi rencana dan catatan dari konteks. Tampilkan sisa, satuan dan vendor. Jika saldo berubah, tampilkan sisa terkini dan minta koreksi jumlah. Jangan meminta Operator memilih rencana yang sama lagi. → `DashboardAnalysis::dailyPlans()` kini menyertakan `waste_record_id`; tombol `Catat realisasi` di beranda Operator mengirim `?waste_record=...&waste_hauling_plan_id=...` agar form realisasi terisi otomatis dari konteks.
- [x] **FABA** — tampilkan dua tindakan produksi dan pemanfaatan sesuai izin. Pada periode terkunci jelaskan “Periode ini sudah ditutup. Hubungi Supervisor.” Pastikan pengguna tidak diminta mengisi formulir yang tidak dapat disimpan. → pesan periode terkunci di `FabaProductionMovementsController` dan `FabaUtilizationMovementsController` diperbarui ke kalimat tersebut.

## UX-03 · Alur pengelola | P1

1. **Koordinator** membuka [kalender](../../resources/js/pages/waste-management/hauling-plans/Index.vue), memilih tanggal dan menekan “Buat rencana”. Tanggal langsung terisi. Saring kandidat bersaldo tersedia dan vendor yang memenuhi syarat. Perlihatkan jumlah dipilih, sisa tersedia dan benturan sebelum pengajuan. Kembali ke tanggal semula sesudah simpan. Pertahankan tampilan daftar untuk tablet sempit. *(sudah tersedia lewat `openPlan(day)`, prefill `form.planned_date`, deteksi benturan & agenda tablet)*
2. **Supervisor** membuka antrean “Perlu ditinjau”. Kelompokkan catatan, rencana, realisasi dan FABA sesuai hak. Tampilkan pengaju, usia antrean, jumlah, satuan dan bukti. Untuk keputusan negatif minta alasan yang bisa ditindaklanjuti. Setelah keputusan berhasil, kembali ke filter dan posisi sebelumnya. Tangani keputusan bersamaan dengan memuat status terkini. *(sudah tersedia melalui `TaskListPanel` / `notifications/Index.vue` & halaman `PendingApproval`)*
3. **Data master** menggunakan satu halaman induk. Kelompokkan B3 (jenis, kategori, karakteristik, sumber), Mitra (vendor dan perjanjian), FABA (tujuan dan peruntukan). Saat jenis belum bisa dibuat karena kategori kosong, sediakan “Tambah kategori” dan kembali ke formulir semula. Untuk Operator, tampilkan “Pilihan belum tersedia. Hubungi Koordinator.” tanpa tautan administrasi. *(dikelompokkan di `app-navigation.ts`; tautan `Tambah kategori` saat kategori kosong ditambahkan di `Types.vue`; pesan Operator di `CreateWasteRecordForm.vue`)*
4. **Tim** menyediakan cari nama, filter peran dan status. Hanya tampilkan tombol reset untuk target yang diizinkan AK-03. Jangan menampilkan tombol hapus atau ubah akun bagi petugas reset. *(sudah tersedia di `Team.vue`)*

## Standar untuk seluruh layar

- Satu judul dan satu tindakan utama per konteks. Hapus petunjuk internal pengembang, nama permission, keterangan AI dan teks yang mengulang judul. Pertahankan alasan penolakan, dampak tindakan, satuan dan petunjuk pemulihan.
- Tampilkan status dengan teks dan ikon. Pastikan fokus keyboard terlihat, dialog mengembalikan fokus, isian punya label dan target sentuh minimal 44 × 44 piksel sebagai sasaran desain.
- Pada tablet potret gunakan satu kolom untuk formulir panjang. Pada lanskap gunakan dua kolom hanya untuk isian terkait. Tombol bawah tidak boleh menutupi isian saat keyboard terbuka. Uji mode gelap, nama organisasi panjang dan pembesaran 200%.
- Simpan tangkapan layar sebelum dan sesudah dengan akun uji dan data identik. Catat jumlah langkah, salah pilih serta waktu penyelesaian sesuai [protokol uji](04-verifikasi.md).
