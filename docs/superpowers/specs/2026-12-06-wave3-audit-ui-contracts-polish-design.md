# Desain Perbaikan Wave 3 — Audit Trail, Kontrak Frontend↔Backend, UX & ESLint Polish

Tanggal: 2026-12-06
Branch kerja: `fix/wave3-audit-ui-contracts-polish` (bercabang dari `staging` @ `2b107f2`)
DDR terkait: `docs/superpowers/decisions/2026-12-06-wave3-audit-ui-contracts-polish-ddr.md`

---

## 1. Tujuan & Ruang Lingkup

Wave 3 menutup seluruh temuan tersisa dari audit menyeluruh pada `staging`: celah audit trail (`M9`), sisa kontrak RBAC/validasi Frontend↔Backend (`H14`), bug UX & kebocoran memori frontend (`M11`, `M12`), serta perbaikan UI minor & 6 diagnostik ESLint non-Prettier (`L1`).

### Cakupan ID Temuan

| Area | ID | Ringkasan Perbaikan |
|---|---|---|
| Audit Trail & Activity Log | `M9`, `H14` | Tambah izin `pengaturan.log-aktivitas` + migrasi data idempoten untuk `super-admin` (DDR-14); `PerPage::resolve()` + validasi `start_date`/`end_date` + modul `permohonan` di `ActivityLogController`; `LogsActivity` di `AssetRequest`; perluas `Role::logOnly`; log diff array terstruktur untuk `RoleController`, `PegawaiService::updateUserAccess`, dan `WorkflowSettingsService::log()` + dukungan array & enum lengkap di `ActivityLogPresenter` (DDR-15). |
| Kontrak Backend, Inertia & CLI | `H14` | Lazy closures `auth`/`notifications` + `role_label` di `HandleInertiaRequests` (DDR-16); per-row `can_manage` & `roleLocked` dinamis via `AccessGuard` + hapus `units` mati di `UserController` & `RoleController` (DDR-17); `can.update`, `defaultUnitId`, gating `$assignableRoles`, dan redirect `pegawais.index` di `PegawaiController`; filter `status` di `AssetMutationController`/`AssetMutationRepository`; filter sesi kedaluwarsa di `ProfileController::edit`; pindahkan otorisasi ke `authorize()` pada `Reject`/`Cancel`/`ReassignApprovalRequest`; validasi email & `--password` di `CreateSuperAdmin`; normalisasi email lowercase di `CreatePegawaiUserRequest`, `UpdateUserRequest`, `ProfileUpdateRequest` (+ `string` pada `current_password`). |
| Komponen Dasar & Modal | `H14`, `M12` | Teruskan `isInvalid`/`isRequired` ke `InputBase`, tambah `pr-9` untuk `type="password"`, ganti `onClick` -> `onPress` pada `input.tsx`; tambah ring merah `isInvalid` & destructure `popoverClassName` di `select.tsx`; kecualikan `disabledIds` pada "Select All" & sinkronisasi hanya saat transisi `false -> true` di `AssetSelectModal.tsx`; migrasikan modal `Cancel`, `Reject`, `Reassign`, & `Close` ke `useForm` agar menampilkan error validasi (DDR-18). |
| Form Transaksi & Aset | `H14`, `M11`, `M12` | Perbaiki kebocoran Blob URL (`URL.revokeObjectURL`), hitung sisa kuota foto Edit (`maxPhotos - existingPhotos.length`), reset `e.target.value`, dan tampilkan error `photos.*` di `AssetForm.tsx`; sembunyikan checkbox baris saat `!can.printLabel` di `Assets/Index.tsx`; tampilkan error `items` & `dokumen`/`dokumen.*` di `PenerimaanForm.tsx`; selaraskan `jenis_mutasi` saat ganti unit asal & reset `target_holder_id` saat ganti unit tujuan + tampilkan error di `AssetMutations/Create.tsx` + tambah filter `status` di `AssetMutations/Index.tsx`; tampilkan error `asset_ids` & gating link di `AssetRequests/Show.tsx`. |
| Halaman Admin & Master | `H14`, `M12`, `L1` | Ganti hardcode `kasubag` dengan `roleLocked` dinamis, hormati `canToggleStatus`/`canDelete`/`canEditEmail`/`allowedScopes`, tampilkan error `is_active`/`unit_scope_override`/`direct_permissions`, perbaiki nomor urut seksi & fallback unit di `Users/Edit.tsx`; gating `can_manage`, pertahankan `per_page`, & hapus `- SIBIMA` di `Users/Index.tsx` & `Show.tsx`; gating `can_manage` di `Roles/Index.tsx` & hapus `-` dari regex slug `RoleForm.tsx`; gating `can.update`, default `unit_id`, opsi `pangkat_golongan` dinamis, tampilkan `display_name` & status aktif riil + reset modal buat akun di `Pegawai/*`; gunakan `_uid` stabil pada step `WorkflowSettings/Edit.tsx` + fallback `'Sistem'`; clamp `safeCurrentPage` di `AssetCategories/Index.tsx`. |
| Profile, Import, Dashboard, Navigasi & ESLint | `H14`, `M12`, `L1` | Angkat state `filter` `ActivityTab` ke `Profile/Edit.tsx` & tampilkan error `email` di `EditNameDialog.tsx`; ganti `setInterval` ke Inertia v2 `usePoll` via `<BatchPoller />` di `Import/Index.tsx` (DDR-18); pakai `role_label`, gating kartu antrean & link `assets.index`, dan arahkan kartu "Mutasi pending" ke `/asset-mutations?status=pending` di `Dashboard.tsx`; gating link `mutasi.view` & fallback `'—'` di `LaporanMutasi/Index.tsx`; perbaiki breadcrumb `#`, double padding, & `isDismissable` di `ActivityLogs/*`; perbaiki highlight sidebar Dashboard dengan query `?unit_id=`, hapus 8 duplikat `- SIBIMA` di `<Head title>`, dan tuntaskan seluruh 6 diagnostik ESLint non-Prettier hingga **0 error & 0 warning**. |

### Sudah Selesai di Wave 1 / Wave 2 (Tidak Diulang)
- `LaporanRusakHilangController::row()` sudah menyertakan `'langkah'` dan sudah teruji (`Wave2ReportsAndDashboardTest`).
- `Import/Index.tsx` sudah menggunakan `batch.jumlah_baru` sebagai penyebut progress bar saat `memproses` (`de10700`).
- `Assets/Show.tsx` sudah meng-gate tombol `"Cetak Label QR"` dengan `can.printLabel` (`5f18c3e`).
- `D4–D6` dan `D7` tetap di luar scope sesuai kesepakatan awal.

---

## 2. Arsitektur Perubahan per Area

### 2.1 Audit Trail & Activity Logs (`M9`, DDR-14, DDR-15)
- **Izin Dinamis (`pengaturan.log-aktivitas`):**
  - Tambahkan `'pengaturan.log-aktivitas' => 'Lihat Log Aktivitas'` di `PermissionSeeder::PERMISSION_GROUPS['Pengaturan']` dan `resources/js/lib/permissions.ts`.
  - Buat migrasi data aditif & idempoten (`add_log_aktivitas_permission`) yang membuat permission `'pengaturan.log-aktivitas'` (guard `'web'`), memberikannya ke role `'super-admin'` bila ada, lalu memanggil `PermissionRegistrar::forgetCachedPermissions()`.
  - Ganti `ActivityLogController:18` menjadi `abort_unless($request->user()->can('pengaturan.log-aktivitas'), 403);` dan `resources/js/config/navigation.ts:59` menjadi `permission: 'pengaturan.log-aktivitas'`.
- **ActivityLogController:**
  - Validasi ringan input tanggal (`start_date`/`end_date` format `Y-m-d` valid via `DateTime::createFromFormat` — input cacat diabaikan/tidak menyebabkan error DB).
  - Gunakan `$perPage = PerPage::resolve($request)` pada `paginate($perPage)` dan kirim `'per_page' => $perPage` di `filters`.
  - Tambahkan `'permohonan' => 'Permohonan Aset'` ke daftar `$modules`.
- **Pencatatan Model & Aksi Eksplisit:**
  - `AssetRequest`: tambahkan `LogsActivity` (`useLogName('permohonan')`, `logOnly(['nomor_permohonan', 'jenis', 'pegawai_id', 'unit_id', 'category_id', 'jumlah', 'keterangan', 'status', 'mutation_id', 'fulfilled_by', 'fulfilled_at', 'catatan_penutupan'])`, `logOnlyDirty()`, `dontLogEmptyChanges()`).
  - `Role`: perluas `logOnly(['name', 'display_name', 'unit_scope', 'unit_head_of', 'description'])`.
  - `RoleController::store()` & `update()`: bandingkan daftar izin tersortir sebelum vs sesudah; jika berubah, catat entri `activity('role')->performedOn($role)->causedBy($request->user())->event('updated')->withChanges(['old' => ['permissions' => $before], 'attributes' => ['permissions' => $after]])->log('updated')`.
  - `PegawaiService::updateUserAccess()`: bandingkan role & direct permissions tersortir sebelum vs sesudah; jika ada perubahan pada salah satunya, catat entri `activity('user')->performedOn($user)->causedBy(auth()->user())->event('updated')->withChanges(['old' => $old, 'attributes' => $new])->log('updated')`.
  - `WorkflowSettingsService::log()`: selain menulis `WorkflowChangeLog`, tulis satu entri `activity('alur')->performedOn($workflow)->causedBy($by)->event($event === 'reset' ? 'updated' : 'updated')->withChanges(['old' => ['steps' => $beforeSummary], 'attributes' => ['steps' => $afterSummary]])->log($event === 'reset' ? 'reset' : 'updated')` dengan ringkasan label langkah terstruktur.
- **ActivityLogPresenter:**
  - Di `humanizeValue()`: tangani `is_array($val)` terlebih dahulu (kosong -> `'-'`, array string/skalar -> `implode(', ', ...)`, array langkah terstruktur -> ringkasan terbaca) sehingga tidak pernah memicu `Array to string conversion`.
  - Tambahkan pemetaan label, enum `AssetRequestStatus`, `AssetReportStatus`, `AssetRequestType`, `AssetReportType`, `unit_scope`/`unit_scope_override` (`all` -> `'Semua Unit'`, `binaan` -> `'Unit & Kelurahan Binaan'`, `own` -> `'Unit Sendiri'`), `fulfilled_by` lookup user, `'permohonan' => 'permohonan aset'`, dan `$subject->nomor_permohonan` di `resolveTargetName()`.

### 2.2 Kontrak Backend, Lazy Inertia & Hardening FormRequest/CLI (`H14`, DDR-16, DDR-17)
- `HandleInertiaRequests::share()`: ubah `'auth'` dan `'notifications'` menjadi closure (`fn () => ...`); tambahkan `'role_label' => $user->roles->first()?->display_name ?? $user->roles->first()?->name` pada `auth.user`, dan guard `$n->data['message'] ?? ''`. Tetap pertahankan `HandleInertiaRequests` di luar `EnsureUserIsActive` pada `bootstrap/app.php`.
- `UserController`:
  - `index()`: eager-load `roles.permissions`, tambahkan `'can_manage' => $actor->canManage($u)` per baris.
  - `show()`: terapkan `$canManage = $actor->canManage($user)` pada `can.manageAccess`, `can.toggleStatus` (`&& $user->id !== $actor->id`), dan `can.delete` (`&& $user->id !== $actor->id`).
  - `edit()`: hapus prop `'units'` yang mati; saring `'roles'` berdasarkan `$actor->covers(...)` (selalu sertakan role milik `$user` saat ini); saring `'permissionGroups'` berdasarkan izin yang dimiliki `$actor`; hitung `'roleLocked' => $user->id === $actor->id && AccessGuard::isHolder($user) && AccessGuard::others([$user->id])->isEmpty()`; kirim `'canToggleStatus'`, `'canDelete'`, `'canEditEmail' => $user->id === $actor->id || $actor->can('user.reset-password')`, dan `'allowedScopes'` berdasarkan cakupan `$actor`.
- `RoleController::index()`: sertakan `'can_manage' => $actor->canManageRole($r)` pada payload tiap role.
- `PegawaiController`: tambahkan `'update' => $user->can('pegawai.update')` di `index()`; tambahkan `'defaultUnitId' => $user->unit_id` di `create()`; hitung `$assignableRoles` di `show()` hanya bila `$canCreateUser && $pegawai->user_id === null` serta kirim `'manageAccess'`; ubah `destroy()` agar `redirect()->route('pegawais.index')`.
- `AssetMutationController::index()` & `AssetMutationRepository::paginateForUser()`: tambahkan dukungan filter opsional `'status'` (`$request->only('search', 'jenis', 'status', 'urut')` agar kunci tidak muncul bila kosong).
- `ProfileController::edit()`: saring `last_activity >= now()->subMinutes((int) config('session.lifetime', 120))->timestamp` memakai `config('session.table', 'sessions')` (tanpa meng-gate pada `session.driver` agar `ProfileSessionTest` tetap hijau).
- `RejectApprovalRequest`, `CancelApprovalRequest`, `ReassignApprovalRequest`: pindahkan cek `canAct`, `canCancel`, `canReassign` ke `authorize(ApprovalWorkflowService $workflow): bool` dan tambah `'min:1'` pada `step_order`.
- `CreateSuperAdmin`: validasi `email` (`required|email|max:255`) dan `--password` (`string|min:8`) sebelum membuat akun.
- `CreatePegawaiUserRequest`, `UpdateUserRequest`, `ProfileUpdateRequest`: tambahkan `prepareForValidation()` untuk menormalkan `email` (`mb_strtolower(trim(...))`), tambahkan `'lowercase'` & `'max:255'`, bandingkan `$target->email` secara case-insensitive, dan tambah `'string'` pada `current_password` di `ProfileUpdateRequest`.

### 2.3 Komponen Dasar, Modal, Form & Polish Frontend (`H14`, `M11`, `M12`, `L1`, DDR-18)
- `input.tsx` & `select.tsx`: perbaiki forwarding `isInvalid`/`isRequired`, padding `pr-9` password, `onPress` pada tombol visibility, ring error pada `SelectValue`, dan bersihkan `popoverClassName` dari rest props.
- `AssetSelectModal.tsx`: kecualikan `disabledIds` pada `keys === 'all'`, sinkronkan state hanya saat transisi `isOpen: false -> true` lewat `wasOpenRef`, clamp `page`, dan pass `selectedKeys` teriris halaman aktif.
- `CancelRequestModal`, `RejectRequestModal`, `ReassignApproverModal`, dan modal Close di `AssetRequests/Show.tsx`: migrasikan ke `useForm` agar error validasi tampil inline dan bersih saat modal ditutup.
- `AssetForm.tsx`: kelola preview URL via `useEffect` + `URL.revokeObjectURL`, potong tambahan foto terhadap sisa kuota (`Math.max(0, maxPhotos - existingPhotos.length)`), reset `e.target.value = ''`, tampilkan error `photos.*`, dan bereskan warning `errorCount`.
- `Import/Index.tsx`: ganti `setInterval` dengan komponen anak `<BatchPoller />` berbasis `usePoll(2000, { only: ['batch', 'preview', 'riwayat'] })`.
- Seluruh halaman admin, transaksi, profil, dashboard, laporan, navigasi, judul `<Head>`, dan 6 diagnostik ESLint diselesaikan sesuai tabel cakupan di atas.

---

## 3. Rencana Verifikasi

1. Setiap task dijalankan dengan TDD (tulis test merah -> verifikasi gagal -> implementasi -> verifikasi hijau -> commit).
2. `vendor/bin/pint` pada seluruh file PHP yang berubah pada branch (`staging...HEAD`).
3. `npx eslint resources/js --rule 'prettier/prettier: off' --format compact` harus exit code 0 (**0 error, 0 warning**).
4. `npm run build` (`tsc && vite build`) harus exit code 0.
5. Seluruh test baru Wave 3 + regresi modul terkait hijau 100%.
