# Design Decision Record (DDR) — Wave 1: Keamanan, RBAC, Mesin Workflow & Manajemen Akses

Tanggal: 2026-12-06
Branch: `staging`
Spec terkait: `docs/superpowers/specs/2026-12-06-wave1-security-rbac-workflow-design.md`

Dokumen ini mencatat keputusan desain penting yang disepakati pada Wave 1 beserta alasan, alternatif yang ditolak, dan dampaknya agar tetap konsisten saat pengembangan maupun audit di masa depan.

---

## DDR-01: Perpindahan Unit Kerja Pegawai (`unit_id`)

- **Status:** Diterima (2026-12-06)
- **Konteks:** Form Edit Pegawai mengirim `unit_id` dan `PegawaiRequest` memvalidasinya, tetapi `PegawaiService::FIELDS` tidak menyertakan `unit_id` sehingga perubahan unit diam-diam dibuang. Selain itu, pegawai dapat memiliki akun login (`users.unit_id`) dan memegang aset BMD (`assets.current_holder_id`).
- **Keputusan:**
  1. `PegawaiService::update()` mengizinkan perubahan `unit_id` (dalam cakupan unit aktor), **tetapi menolak perubahan** dengan error validasi jika pegawai masih memegang minimal 1 aset (`$pegawai->assets()->exists()`). Pegawai wajib menyelesaikan pengembalian atau mutasi aset terlebih dahulu sebelum dipindahkan unit.
  2. Ketika perpindahan unit disetujui (0 aset dipegang), `pegawais.unit_id` dan `users.unit_id` milik akun login yang terhubung disinkronkan secara atomik dalam satu `DB::transaction()`.
- **Alternatif yang ditolak:**
  - *Izinkan pindah unit meski masih memegang aset:* Menciptakan inkonsistensi akuntabilitas BMD (aset tercatat milik Unit A tetapi dipegang pegawai Unit B).
  - *Kunci `unit_id` menjadi read-only di Edit Pegawai:* Menyulitkan administrasi mutasi pegawai antar kelurahan/kecamatan tanpa jalur resmi di aplikasi.
- **Konsekuensi:** Admin harus memproses pengembalian/mutasi aset yang dipegang pegawai sebelum mengubah unit pegawai; data penguasaan aset dan cakupan unit login selalu sinkron.

---

## DDR-02: Pesan Login untuk Akun yang Dinonaktifkan

- **Status:** Diterima — Accepted Risk (2026-12-06)
- **Konteks:** `LoginRequest::authenticate()` memanggil `Auth::attempt()` terlebih dahulu, lalu bila kredensial cocok tetapi `$user->is_active === false`, sesi dilogout dan menampilkan pesan *"Akun Anda sedang dinonaktifkan oleh administrator. Silakan hubungi Kasubag."* Secara teoritis ini bertindak sebagai *password-validity oracle* untuk akun nonaktif.
- **Keputusan:** Pertahankan pesan informatif akun dinonaktifkan pada `LoginRequest` (sesuai kontrak `UserLoginSecurityTest`). Risiko oracle diterima karena SIBIMA adalah sistem internal pemerintahan tanpa registrasi publik, dan dimitigasi oleh rate-limit 5 percobaan per `email|ip` + middleware `throttle:6,1`, ditambah pencatatan percobaan sebagai `gagal` di `login_logs` dan invalidasi sesi saat penonaktifan.
- **Alternatif yang ditolak:**
  - *Cek `is_active = true` di dalam `Auth::attempt()` dan tampilkan `auth.failed` generik:* Memperketat keamanan terhadap enumeration/oracle, tetapi membingungkan pegawai internal yang dinonaktifkan (mengira password salah dan berulang kali minta reset password).
- **Konsekuensi:** `NewPasswordController` tetap menolak reset password bagi akun nonaktif (`is_active = true`) tanpa membocorkan status di pesan error, dan `Login.tsx` menampilkan `flash.error` saat sesi aktif diputus oleh `EnsureUserIsActive`.

---

## DDR-03: Validasi Ketat `persetujuan.act` & `is_active` di Pengaturan Alur

- **Status:** Diterima — **Menggantikan (Supersedes)** `docs/superpowers/specs/2026-10-09-permission-sepenuhnya-dinamis-design.md` §3.2 baris `persetujuan.act` (2026-12-06)
- **Konteks:** Pada spec 2026-10-09, `UpdateWorkflowRequest` hanya menampilkan peringatan non-blocking di UI apabila role/user pada langkah alur belum memiliki izin `persetujuan.act`, dan juga tidak mengecek `is_active = true`. Akibatnya admin dapat menyimpan konfigurasi alur yang langsung membuat pengajuan baru macet (0 approver aktif yang bisa bertindak).
- **Keputusan:** `UpdateWorkflowRequest` **menolak keras** (validation error) penyimpanan konfigurasi alur apabila:
  1. Langkah bertipe `role` tidak memiliki minimal 1 user **aktif** (`is_active = true`) yang memegang izin `persetujuan.act`.
  2. Langkah bertipe `user` menunjuk user yang tidak aktif, tidak memiliki role, atau tidak memegang izin `persetujuan.act`.
  Indikator `can_act` pada payload `WorkflowSettingsController::edit()` tetap dipertahankan agar UI dapat menampilkan tanda peringatan lebih awal sebelum tombol simpan ditekan.
- **Alternatif yang ditolak:**
  - *Pertahankan peringatan non-blocking untuk `persetujuan.act`, hanya blokir user nonaktif:* Memberi fleksibilitas urutan konfigurasi (atur alur dulu baru beri izin di menu Role), tetapi membuka risiko alur aktif tersimpan dalam keadaan deadlock di produksi.
- **Konsekuensi:** Admin harus memastikan role/user target sudah aktif dan memegang izin `persetujuan.act` di menu Role/Pengguna sebelum menetapkannya di Pengaturan Alur. Test lama `WorkflowSettingsTest` (`verifikator`) diperbarui untuk menyesuaikan aturan baru ini.

---

## DDR-04: Invarian `AccessGuard` Wajib Mencakup Cakupan Global (`unit_scope = all`)

- **Status:** Diterima (2026-12-06)
- **Konteks:** `AccessGuard` sebelumnya hanya memeriksa keberadaan minimal 1 user aktif dengan izin `pengaturan.role` dan `user.manage-access`. Karena `super-admin` dibuat lewat CLI dengan `unit_id = null`, menurunkan `unit_scope` role `super-admin` (atau `unit_scope_override` pribadi) ke `own`/`binaan` menyebabkan `accessibleUnitIds()` mengembalikan `[]`, sehingga `canManage()` dan `canManageRole()` selalu `false` (self-lockout permanen). Selain itu, user bercakupan sempit dengan izin langsung bisa terhitung sebagai holder terakhir.
- **Keputusan:** Pemegang kendali akses (`AccessGuard::isHolder`) didefinisikan sebagai user **aktif** yang memiliki **cakupan global** (`accessibleUnitIds() === null`, yaitu memiliki role dan effective `unit_scope === 'all'`) **dan** memegang semua izin `AccessGuard::REQUIRED`. Invarian ini ditegakkan secara atomik (dalam transaksi + `lockForUpdate()`) pada `UserController::update`, `UserController::toggleStatus` (saat nonaktif), `UserController::destroy`, dan `UpdateRoleRequest` (baik saat mengubah `permissions` maupun hanya mengubah `unit_scope`).
- **Alternatif yang ditolak:**
  - *Hardcode pengecualian khusus nama role `super-admin`:* Melanggar prinsip Dynamic RBAC (tidak ada nama role bawaan tertanam di aturan bisnis).
- **Konsekuensi:** Sistem tetap 100% bebas dari hardcode nama role, sekaligus mustahil kehilangan pengelola akses global secara tidak sengaja.

---

## DDR-05: Proteksi Penghapusan User & Custom Role yang Terkait Audit/Workflow

- **Status:** Diterima (2026-12-06)
- **Konteks:** Menghapus akun user yang pernah membuat dokumen transaksi (`BeritaAcaraPenerimaan`, `AssetMutation`, `AssetReport`, `AssetRequest`, `ApprovalRequest`) atau `WorkflowChangeLog` memicu crash HTTP 500 dari FK `RESTRICT` MySQL, sedangkan `nullOnDelete()` pada `approver_user_id` membuat langkah persetujuan deadlock. Demikian pula menghapus/mengganti nama custom role yang dirujuk `approver_role` memicu `RoleDoesNotExist` (500) saat runtime.
- **Keputusan:**
  1. **User:** Blokir penghapusan dengan pesan ramah (anjurkan penonaktifan akun) apabila user masih memiliki jejak pada `approval_actions`, 6 tabel pembuat dokumen/log (`approval_requests`, `berita_acara_penerimaans`, `asset_mutations`, `asset_reports`, `asset_requests`, `workflow_change_logs`), `workflow_steps`, atau `approval_request_steps` yang masih `pending`.
  2. **Custom Role:** Blokir penghapusan apabila dirujuk `workflow_steps` atau `approval_request_steps` (`pending`); saat nama teknis custom role diubah di `RoleController::update()`, cascade-update `approver_role` pada `workflow_steps` dan `approval_request_steps` dalam transaksi yang sama. Sebagai jaring pengaman tambahan, `ApprovalWorkflowService::approversFor()` memakai `whereHas('roles', ...)` alih-alih `User::role()` agar tidak pernah melempar `RoleDoesNotExist`.
- **Alternatif yang ditolak:**
  - *Mengubah semua FK `created_by` menjadi `nullOnDelete()`:* Menghilangkan jejak akuntabilitas siapa pembuat dokumen BMD (pelanggaran audit trail pemerintahan).
- **Konsekuensi:** Jejak audit pembuat dokumen & approver tetap utuh selamanya; nonaktifkan akun (`is_active = false`) menjadi standar operasional saat pegawai pensiun/mutasi keluar.

---

## DDR-06: Sentralisasi Pemutusan Sesi via `SessionInvalidator`

- **Status:** Diterima (2026-12-06)
- **Konteks:** Sebelumnya hanya `ProfileSessionController` yang menghapus baris tabel `sessions` dan memutar `remember_token`. Perubahan/reset password serta penonaktifan/reset password oleh admin tidak memutus sesi aktif lain atau cookie `remember_token`, sehingga perangkat lama tetap aktif (atau hidup kembali saat akun diaktifkan ulang).
- **Keputusan:** Sediakan satu helper ringkas `App\Support\SessionInvalidator` (`invalidateOthers` & `invalidateAll`) yang menghapus baris `sessions` terkait dan memutar `remember_token` via `saveQuietly()`, lalu panggil di semua titik perubahan kredensial/status (`PasswordController`, `NewPasswordController`, `UserController::update`/`toggleStatus`, dan `ProfileSessionController`).
- **Alternatif yang ditolak:**
  - *Duplikasi query `DB::table('sessions')` & `Str::random(60)` di tiap controller:* Rawan inkonsisten dan mudah terlewat saat ada fitur baru.
- **Konsekuensi:** Setiap perubahan password atau penonaktifan akun menjamin seluruh sesi perangkat lain dan cookie remember-me langsung tidak berlaku.
