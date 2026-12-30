# 02 · Master mandiri untuk setiap organisasi

[Indeks](README.md) · Prasyarat AK-01 · [Uji penerimaan](04-verifikasi.md)

## MD-01 · Pastikan organisasi siap sebelum dipakai | P0

Gunakan [TenantService](../../app/Services/TenantService.php) dan [migrasi tenant](../../database/migrations/tenant). Pertahankan tabel tenant yang ada. Jangan memindahkan seluruh master ke public atau menambahkan organisasi pada setiap tabel tanpa kebutuhan teruji.

- [x] Petakan entitas, kolom wajib, kunci unik, status aktif, relasi dan riwayat pemakaian. Bedakan [sumber limbah](../structured-waste-sources.md) sebagai lokasi/proses penghasil dari kategori sebagai klasifikasi jenis. → diverifikasi terhadap migrasi tenant (`waste_categories`, `waste_characteristics`, `waste_types`, `waste_sources`, `faba_internal_destinations`, `faba_purposes`).
- [x] Buat pemeriksaan kesiapan per organisasi. Bedakan skema tidak siap, tabel siap tetapi kosong, referensi belum lengkap dan siap beroperasi. Periksa tabel pada skema tujuan secara eksplisit karena search path juga memuat public. → `App\Services\TenantReadinessService` (`schema_not_ready` / `empty` / `incomplete_references` / `ready`) dan ditampilkan di `admin/Organizations.vue`.
- [x] Bila pengguna hanya punya satu organisasi, gunakan otomatis dan tampilkan namanya. Untuk pengguna biasa jangan sediakan pemilih lintas organisasi. Super Admin memilih target dari administrasi organisasi untuk pemasangan paket. Tampilkan nama dan kode sebelum konfirmasi. Jangan menyisipkan data saat login, membuka halaman atau berganti pilihan. → pratinjau & instalasi paket awal Super Admin di `OrganizationsController` dengan konfirmasi `confirm_code`.
- [x] Bungkus pekerjaan latar dengan konteks organisasi yang diverifikasi ulang dan pulihkan skema sebelumnya meski gagal. Sertakan organisasi dan izin relevan dalam kunci cache pilihan atau hasil pencarian. → `TenantReadinessService::runInVerifiedContext()` dan `lookupCacheKey()`, serta `TenantService::withRestoredSchema()` yang tidak lagi menutupi exception asli.

**Bukti** — dua organisasi bisa memakai kode jenis yang sama dengan nama berbeda. Pindah konteks tidak mengubah data atau menambah baris.

## MD-02 · Paket awal yang bisa disesuaikan | P1, setelah MD-01

| Kelompok | Isi awal yang diusulkan | Aturan |
|---|---|---|
| Kategori dan karakteristik B3 | Daftar yang disahkan pemilik proses | Salin dahulu sebagai referensi lokal |
| Jenis limbah | Kode, nama, satuan dan masa simpan yang sudah diverifikasi sesuai struktur tabel | Hubungkan kategori dan karakteristik dengan ID lokal. Jangan menebak ketentuan masa simpan |
| Sumber limbah | Contoh kandidat seperti Bengkel atau Gudang | Aktifkan setelah pengelola memastikan lokasi benar. Gunakan pemetaan karena sumber memiliki nama dan ID |
| Tujuan internal dan peruntukan FABA | Hanya daftar yang relevan bagi organisasi | Slug permanen. Nama dan status dapat disesuaikan |
| Vendor dan perjanjian | Kosong sampai dokumen organisasi tersedia | Jangan menyalin identitas, lisensi, kontrak atau masa berlaku organisasi lain |
| Saldo awal, kapasitas, pengguna dan transaksi | Di luar paket | Gunakan alur penetapan masing-masing |

1. Siapkan paket berversi dalam repositori, dengan kunci stabil per entri. Validasi duplikasi dan rujukan sebelum menulis. Pemilik proses menandai entri yang layak aktif. Sediakan opsi “Mulai kosong” bila paket belum disahkan.
2. Tambahkan pemasang terpisah dari [DatabaseSeeder](../../database/seeders/DatabaseSeeder.php) yang juga membuat data pengujian. Untuk organisasi baru panggil setelah migrasi dalam transaksi provisioning, masuk kembali ke skema tujuan secara eksplisit karena migrator memulihkan konteks. Pastikan kegagalan membatalkan seluruh pemasangan.
3. Catat versi, kunci paket, UUID lokal, waktu dan aktor dalam tabel pemetaan tenant bila belum ada padanannya. Gunakan batas unik per paket dan kunci entri lintas versi. Kunci proses per organisasi agar dua klik tidak menggandakan data. Terapkan urutan induk lalu anak.
4. Organisasi lama menggunakan pratinjau “Baru / Sudah terhubung / Konflik / Dilewati”. Konflik kode dengan entri lokal yang belum terhubung harus diselesaikan pengelola. Jangan mencocokkan otomatis berdasarkan nama atau menimpa nama, status dan relasi lokal. Lewati anak bila induknya belum jelas.
5. Pasang hanya entri yang disetujui. Pembaruan versi bersifat pilihan. Simpan ringkasan hasil dan audit. Entri yang sudah dinonaktifkan tidak boleh aktif kembali karena pemasangan ulang.

**Contoh penerimaan** — A dan B memasang paket yang sama. A mengganti “Bengkel” menjadi “Bengkel Turbin”. Setelah pemasangan ulang, A tetap memiliki satu sumber bernama “Bengkel Turbin”, B tetap “Bengkel”, dan templat asal tetap utuh.

## MD-03 · Pengelolaan dan histori | P1, setelah AK-02 dan MD-01

- [x] Untuk Supervisor dan Koordinator, berikan view/create/edit bagi `waste_types`, `waste_categories`, `waste_characteristics`, `vendors`, `faba_master` dan izin baru `waste_sources`. Sinkronkan [rute](../../routes/waste-management.php), [controller](../../app/Http/Controllers/WasteManagement/MasterData), Form Request, UI dan API yang tersedia. Pertahankan aturan [perjanjian vendor](../vendor-agreements.md). Registrasi izin FABA perlu penugasan eksplisit. → izin `waste_sources.{view,create,edit}` ditambahkan di `PermissionsSeeder`, `RolePermissionsSeeder`, `CoordinatorRoleSeeder`, `SyncStandardRolePermissions`, rute `master-data.sources.*`, dan `SourcesController`; `faba_master.*` tetap opt-in eksplisit lewat `OperationalToolsPermissionsSeeder`.
- [x] Tampilkan pencarian, filter aktif/nonaktif, status pemakaian dan satu aksi tambah. Untuk akun tersebut gunakan nonaktifkan, tanpa hak hapus permanen. Periksa efek penonaktifan induk terhadap anak aktif. Minta pengguna memindahkan atau menonaktifkan anak dahulu, tanpa perubahan berantai diam-diam. → penjaga penonaktifan induk aktif ditambahkan pada `CategoriesController` dan `CharacteristicsController` (diuji `MdMasterOrganizationTest`).
- [x] Master yang sudah digunakan tetap tersedia untuk membaca transaksi lama. Kunci perubahan kode, satuan atau masa simpan yang mengubah interpretasi histori. Buat versi/entri pengganti untuk perubahan substantif. Periksa laporan yang membaca nama lewat relasi langsung dan gunakan nilai historis tersimpan bila diperlukan. Jangan mengarang nama masa lalu. → `TypesController::update()` mengunci perubahan `code` dan `storage_period_days` bila jenis limbah sudah dipakai `waste_records` (diuji `MdMasterOrganizationTest`).
- [x] Pada transaksi baru, saring pilihan aktif yang sah dan validasi ulang saat simpan. Untuk edit transaksi lama, pertahankan nilai nonaktif yang tidak berubah sesuai aturan modul. Tolak pemilihan baru yang sudah nonaktif, kedaluwarsa atau berbeda tenant. Uji dengan [ActiveMasterValidationTest](../../tests/Feature/WasteManagement/ActiveMasterValidationTest.php).
- [x] Untuk Operator gunakan pilihan ringkas terpisah dari CRUD. Periksa `/api/v1/lookups`, opsi FABA dan formulir web. Pastikan sumber terstruktur tersedia di jalur yang dipakai klien. Hindari mengirim kontrak penuh. Simpan audit organisasi, aktor, waktu, entitas dan perubahan yang relevan. → `waste_sources` aktif (`id`, `name`) kini tersedia di `/api/v1/lookups`.

**Bukti** — Supervisor A menambah sumber, Koordinator A mengubahnya, Operator A memilihnya tanpa dapat membuka halaman master. Nonaktifkan sumber, lalu bandingkan detail transaksi dan laporan lama sebelum dan sesudah.
