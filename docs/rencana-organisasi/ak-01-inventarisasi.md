# AK-01 · Inventarisasi sebelum perubahan hak akses

> Snapshot historis sebelum AK-02 dan AK-03. Gunakan [matriks sasaran](README.md) serta pratinjau peran untuk menilai kondisi terbaru.

Dibuat sebagai bukti tiket AK-01. Sumber: definisi rute (`routes/web.php`, `routes/waste-management.php`, `routes/api.php`) dibaca langsung dari koleksi rute aplikasi, dan pemetaan peran–izin dari seeder instalasi baru (`RolesSeeder`, `PermissionsSeeder`, `RolePermissionsSeeder`, `CoordinatorRoleSeeder`, `OperationalToolsPermissionsSeeder`). Tabel ini menggambarkan **instalasi baru**; produksi dapat menyimpang dan harus diperiksa terpisah (peran kustom, izin tambahan eksplisit `OperationalToolsPermissionsSeeder`).

## Pemetaan peran standar (instalasi baru)

| Peran | Izin inti (ringkas) |
|---|---|
| Super Admin | Semua izin, melewati pemeriksaan `is_super_admin`, pilih organisasi eksplisit |
| Admin | Semua kecuali modul `organizations`; tambahan `roles.view`, `roles.manage` |
| Supervisor | Master data (lihat/tambah/ubah B3+vendor), semua catatan + keputusan, pengangkutan + keputusan, dashboard, FABA lengkap termasuk `faba_reports.export` dan `faba_opening_balance.manage`, `users.view`, `roles.view` |
| Koordinator | Catatan: lihat semua/milik sendiri, buat, ubah milik sendiri, ajukan, **setujui/tolak (perubahan lokal)**; pengangkutan: lihat, buat rencana, ajukan, batalkan — **tanpa keputusan**; FABA: produksi/pemanfaatan/koreksi lihat-buat-ubah, rekap, ekspor, pengajuan bulanan tanpa keputusan; master data: lihat saja |
| Operator | Catatan: **lihat semua (temuan)**, lihat milik sendiri, buat, ubah milik sendiri, ajukan; pengangkutan: lihat milik sendiri, buat, ajukan, batalkan; **dashboard, rekap FABA, koreksi stok, ekspor FABA (temuan)**; master data: lihat saja |

Izin opt-in yang tidak pernah diberikan seeder: `faba_master.view/create/edit`, `operational_audit.view`.

## Rute web — syarat izin middleware

Rute tanpa `permission:` middleware hanya butuh auth+verified; pemeriksaan lanjutan di controller.

| Rute | Izin |
|---|---|
| `dashboard` | — (konteks organisasi wajib) |
| `admin.organizations.*` | `super_admin` |
| `admin.users.index` | `users.view` · store `users.create` · update/password `users.edit` · destroy `users.delete` |
| `admin.roles.index` | `roles.view` · update `roles.manage` |
| `waste-management.b3.dashboard`, `reports.*` (XLSX/PDF), `balance.*`, `records.export.csv` | `waste_records.view_all` **atau `view_own` (temuan)** |
| `waste-management.dashboard` | `dashboard.view` |
| `waste-management.audit.index` | `operational_audit.view` (opt-in) |
| `waste-management.records.*` | index/show/export `view_all|view_own` · create/store `create` · edit/update `edit_own|edit_all` · submit/return-to-draft `submit` · approve `approve` · reject `reject` · delete `delete` |
| `waste-management.hauling-plans.*` | index/show `view_all|view_own|approve|reject` · store `submit` · approve/close `approve` · reject `reject` · schedule `submit|approve|reject` |
| `waste-management.haulings.*` | index `view_all|view_own` · create `create` · store `submit` · show/attachment `view_all|view_own|approve|reject` · pending `approve|reject` · keputusan `approve`/`reject` · cancel `cancel` |
| `waste-management.faba.*` | produksi/pemanfaatan/koreksi: lihat/buat/ubah/hapus per modul · rekap `faba_recaps.view` · saldo awal & kapasitas `faba_opening_balance.manage` · pengajuan bulanan `faba_approvals.*` · laporan `faba_reports.export` · dashboard `faba_dashboard.view` |
| `waste-management.master-data.categories/characteristics/types/vendors.*` | `waste_{categories,characteristics,types,vendors}.{view,create,edit,delete}` |
| `waste-management.master-data.sources.*` | **memakai izin `waste_categories.*` (temuan)** |
| `waste-management.master-data.faba.*` | `faba_master.*` (opt-in) |
| `waste-management.master-data.vendor-agreements.*` | `vendors.create` / `vendors.edit` |
| `waste-management.geo.*`, `notifications.*` | — (tanpa middleware izin) |

## Rute API v1 — pemeriksaan di controller

Seluruh rute di bawah hanya memakai `auth.api` + `tenant.schema`; **tidak ada middleware izin**. Pemeriksaan dilakukan manual di controller:

| Endpoint | Pemeriksaan internal |
|---|---|
| `auth.login/logout/me`, `me`, `profile.*` | — (profil sendiri) |
| `waste-records.*` (index/show/store/update/destroy/submit/approve/reject/return-to-draft) | lengkap per aksi (view_all/view_own/create/edit_own/edit_all/delete/approve/reject/submit) |
| `waste-records/export/csv`, `faba/production/export/csv`, `faba/utilization/export/csv` | `waste_records.view_all|view_own` / `faba_production.view` / `faba_utilization.view` |
| `waste-haulings.*` | per aksi di controller (lihat controller) |
| `hauling-plans.*` | satu-satunya grup API dengan middleware izin eksplisit (sama dengan web) |
| `faba/production|utilization|adjustments.*` | per aksi di controller |
| `faba/recaps.*`, `faba/approvals.*`, `faba/movements.*` | per aksi di controller |
| `faba/dashboard`, `faba/options` | recap dashboard tanpa pemeriksaan izin eksplisit |
| `dashboard` (Bootstrap) | tanpa pemeriksaan izin — **menghitung total B3 & FABA organisasi untuk semua pengguna (temuan)** |
| `lookups` | tanpa pemeriksaan izin (pilihan formulir) |
| `mobile/operations`, `mobile/plan-candidates` | tanpa pemeriksaan izin eksplisit (lihat AK-02) |
| `users`, `users/{id}`, `roles`, `roles/{id}` | `users.view` / `roles.view` |
| `master-data/{categories,characteristics,types,vendors}` | per aksi di controller |
| `geo/config`, `geo/{event}/{reference}`, `geo/photo/{tag}` | — |

## Selisih yang ditindaklanjuti

1. **Operator mendapat `waste_records.view_all`** → daftar menampilkan seluruh catatan organisasi, bukan hanya miliknya. → AK-02.
2. **Rute B3 analitik (dashboard B3, laporan, neraca, ekspor) menerima `view_own`** → Operator dan Koordinator tanpa izin khusus tetap bisa membuka halaman analitik. → AK-02 (izin baru `b3_dashboard.view`, `b3_reports.view`, `b3_balance.view`, `b3_reports.export`).
3. **Operator mendapat `faba_recaps.view`, `faba_reports.export`, `faba_adjustments.*`, `faba_approvals.view/submit`, `faba_dashboard.view`** → akses rekap, koreksi stok, pengajuan bulanan, dan ekspor. → AK-02.
4. **Sumber limbah memakai izin kategori** (`waste_categories.*`) meski tabel terpisah → tidak bisa dipisah antar peran. → MD-03 (izin `waste_sources.*`).
5. **API dashboard/lookups/mobile-operations tanpa izin eksplisit** → ringkasan organisasi tampil bagi semua pengguna API. → AK-02 poin 4–5 (kemampuan terhitung server).
6. **Rute geo dan notifikasi tanpa middleware izin** — geo menyimpan konfigurasi; perlu verifikasi aksi vs letak. → AK-02.
7. **Koordinator dapat `waste_records.approve/reject`** (perubahan lokal `CoordinatorRecordReviewSeeder`) — dipertahankan sesuai batas keputusan README; tidak disentuh proyek ini.
