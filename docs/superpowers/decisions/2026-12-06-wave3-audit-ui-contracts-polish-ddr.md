# Design Decision Record (DDR) — Wave 3: Audit Trail, Kontrak Frontend↔Backend, UX & ESLint Polish

Tanggal: 2026-12-06
Branch: `fix/wave3-audit-ui-contracts-polish` (dari `staging` @ `2b107f2`)
Spec terkait: `docs/superpowers/specs/2026-12-06-wave3-audit-ui-contracts-polish-design.md`

Dokumen ini melanjutkan nomor DDR dari Wave 1 (`DDR-01` s.d. `DDR-06`) dan Wave 2 (`DDR-07` s.d. `DDR-13`) untuk mencatat keputusan desain pada Wave 3.

---

## DDR-14: Izin Dinamis `pengaturan.log-aktivitas` + Migrasi Data Idempoten

- **Status:** Diterima (2026-12-06)
- **Konteks:** `ActivityLogController::index()` dan item navigasi `Log Aktivitas` (`resources/js/config/navigation.ts`) sebelumnya meng-hardcode role `'super-admin'`. Ini bertentangan dengan arsitektur Dynamic RBAC SIBIMA (seluruh akses halaman harus berbasis permission agar dapat didelegasikan lewat Pengaturan Role). Selain itu, `PermissionSeeder` sengaja tidak menyentuh role yang sudah memiliki izin pada database eksisting (`PermissionSeederSafetyTest`).
- **Keputusan:**
  1. Tambahkan permission baru `'pengaturan.log-aktivitas'` di `PermissionSeeder::PERMISSION_GROUPS['Pengaturan']` dan `resources/js/lib/permissions.ts`.
  2. Sertakan migrasi data aditif & idempoten (`add_log_aktivitas_permission`, mengikuti pola `2026_10_13_000002_align_permissions_with_enforcement.php`) yang membuat permission `'pengaturan.log-aktivitas'` dan memberikannya kepada role `'super-admin'` eksisting.
  3. Ganti pengecekan role `'super-admin'` di `ActivityLogController` dan `navigation.ts` menjadi pengecekan permission `'pengaturan.log-aktivitas'`.
- **Alternatif yang ditolak:**
  - *Menggunakan izin eksisting `pengaturan.role`:* Menggabungkan dua tanggung jawab berbeda (audit log sistem vs pengelolaan role) dan mencegah pendelegasian auditor baca-saja tanpa hak mengubah role.
- **Konsekuensi:** Akses Log Aktivitas kini 100% dinamis, tetap otomatis dimiliki `super-admin` baik di instalasi baru maupun database produksi/staging eksisting, dan mematuhi kontrak `PermissionCatalogTest`.

---

## DDR-15: Diff Array Terstruktur di `activity_log` & Dukungan Array pada `ActivityLogPresenter`

- **Status:** Diterima (2026-12-06)
- **Konteks:** Perubahan izin pada `RoleController` (`syncPermissions`), perubahan role/izin langsung pada `PegawaiService::updateUserAccess()`, dan perubahan langkah pada `WorkflowSettingsService` tidak tercatat pada `activity_log`. Di sisi lain, `ActivityLogPresenter::humanizeValue()` langsung melakukan `(string) $val` pada fallback akhir — yang melempar `ErrorException: Array to string conversion` bila ada nilai array di `attribute_changes`.
- **Keputusan:**
  1. Simpan diff perubahan `permissions`, `roles`, `direct_permissions`, dan `steps` sebagai array terstruktur pada `withChanges(['old' => ..., 'attributes' => ...])`, dan **hanya catat** ketika daftar tersortir benar-benar berubah (mencegah entri kosong yang bising).
  2. Tambahkan penanganan `is_array($val)` secara defensif di awal `ActivityLogPresenter::humanizeValue()` untuk memformat array kosong menjadi `'-'`, daftar string/skalar menjadi teks terpisah koma, dan daftar langkah alur menjadi ringkasan terbaca (`"1. Verifikasi Kasubag (kasubag)"`).
- **Alternatif yang ditolak:**
  - *Menggabungkan array menjadi string koma sebelum dicatat ke DB:* Menghilangkan struktur array asli di kolom JSON `attribute_changes` sehingga menyulitkan query/analisis audit di masa depan.
- **Konsekuensi:** Seluruh mutasi hak akses, permohonan aset (`AssetRequest`), dan konfigurasi alur tercatat lengkap di `/pengaturan/log-aktivitas` dan dapat diinspeksi di `DiffInspectorModal` tanpa risiko crash konversi array.

---

## DDR-16: Lazy Closures di `HandleInertiaRequests` dengan Posisi Middleware Tetap di Luar `EnsureUserIsActive`

- **Status:** Diterima (2026-12-06)
- **Konteks:** `HandleInertiaRequests::share()` sebelumnya membangun prop `'auth'` dan `'notifications'` secara eager di awal setiap request sebelum `$next($request)` dijalankan. Akibatnya, request redirect (`POST`/`PUT`/`PATCH`/`DELETE`), unduhan PDF/Excel, serta request dari user nonaktif (yang langsung di-logout oleh `EnsureUserIsActive`) tetap mengeksekusi query role, permission, unit, dan notifikasi.
- **Keputusan:** Bungkus prop `'auth'` dan `'notifications'` dalam lazy closure (`fn () => ...`) di `HandleInertiaRequests::share()`, dan **pertahankan** posisi `HandleInertiaRequests` di luar `EnsureUserIsActive` pada `bootstrap/app.php`.
- **Alternatif yang ditolak:**
  - *Memindahkan `EnsureUserIsActive` sebelum `HandleInertiaRequests`:* Melewati post-processing response milik Inertia sehingga redirect `302` dari request Inertia `PUT`/`PATCH`/`DELETE` tidak otomatis dikonversi menjadi `303` dan kehilangan header `Vary: X-Inertia` kecuali diduplikasi manual di `EnsureUserIsActive`.
- **Konsekuensi:** Nol query `auth`/`notifications` pada redirect, unduhan file, maupun penolakan user nonaktif (karena closure hanya dievaluasi saat controller benar-benar merender `Inertia::render()`), sambil menjaga 100% kompatibilitas protokol Inertia v2.

---

## DDR-17: Gating Hak Akses Per-Baris (`can_manage`) & `roleLocked` Dinamis via `AccessGuard`

- **Status:** Diterima (2026-12-06)
- **Konteks:** Halaman `Users/Index`, `Users/Show`, `Users/Edit`, `Roles/Index`, dan `Pegawai/Index` sebelumnya hanya memeriksa izin global (atau meng-hardcode `user.role === 'kasubag'` di `Users/Edit.tsx:88`), sehingga menampilkan tombol Edit/Nonaktifkan/Hapus pada target di luar cakupan delegasi (mis. `super-admin` dilihat oleh pengelola bercakupan sempit) yang berujung error HTTP 403 saat diklik.
- **Keputusan:**
  1. Hitung izin efektif per target di server menggunakan `$actor->canManage($target)` (`UserController::index`/`show`) dan `$actor->canManageRole($role)` (`RoleController::index`), lalu kirimkan flag `can_manage` pada payload baris.
  2. Di `UserController::edit()`, saring daftar `roles` & `permissionGroups` sesuai `$actor->covers(...)`, kirim `canToggleStatus`, `canDelete`, `canEditEmail`, `allowedScopes`, serta hitung `roleLocked` secara dinamis memakai `AccessGuard::isHolder($user) && AccessGuard::others([$user->id])->isEmpty()` (menghapus hardcode `'kasubag'` dari UI).
- **Alternatif yang ditolak:**
  - *Menghitung delegasi `covers()` di sisi client:* Menduplikasi logika keamanan RBAC di TypeScript dan mengharuskan pengiriman seluruh metadata izin user lain ke browser.
- **Konsekuensi:** UI selalu selaras dengan batas otorisasi backend (tidak ada lagi tombol aktif yang memicu 403) dan bebas dari nama role yang di-hardcode.

---

## DDR-18: Migrasi Polling Import ke Inertia v2 `usePoll`, Modal Persetujuan ke `useForm`, & Perbaikan `Input`/`Select` Invalid State

- **Status:** Diterima (2026-12-06)
- **Konteks:**
  1. `Import/Index.tsx` menggunakan `setInterval(() => router.reload(...), 2000)` yang tidak berhenti otomatis saat tab browser tidak aktif dan dapat bertabrakan dengan navigasi pengguna. Di `@inertiajs/react` v2.3.28, hook `usePoll` membuat closure `start`/`stop` baru tiap render, sehingga memanggilnya dengan `useEffect` berisiko re-trigger atau warning `exhaustive-deps`.
  2. Modal `Cancel`, `Reject`, `Reassign`, dan `Close` memakai `router.post` tanpa membaca `errors`, sehingga pesan validasi backend hilang tanpa umpan balik.
  3. Komponen dasar `Input` tidak meneruskan `isInvalid` ke `InputBase` dan kurang `pr-9` pada `type="password"`, sementara `SelectValue` tidak menampilkan ring error merah saat `isInvalid={true}`.
- **Keputusan:**
  1. Gunakan komponen anak kecil `<BatchPoller />` yang hanya di-mount saat batch aktif (`{active && <BatchPoller />}`) dan memanggil `usePoll(2000, { only: ['batch', 'preview', 'riwayat'] })` — otomatis mulai saat mount dan berhenti saat unmount tanpa `useEffect` dan tanpa warning ESLint.
  2. Migrasikan keempat modal persetujuan/penutupan ke `useForm` untuk menampilkan error validasi inline serta membersihkan state & error saat ditutup.
  3. Perbaiki `Input` dan `Select` di komponen dasar sehingga seluruh form di aplikasi otomatis mendapat indikator invalid dan padding password yang benar.
- **Alternatif yang ditolak:**
  - *Tetap memakai `setInterval` dengan `document.visibilityState` manual:* Mengulang fungsionalitas bawaan Inertia v2 `usePoll`.
- **Konsekuensi:** Polling lebih hemat bandwidth dan aman terhadap navigasi, validasi seluruh modal persetujuan transparan ke pengguna, dan konsistensi visual validasi form terjamin secara global.
