# Navigasi Sebelumnya / Selanjutnya pada Halaman Detail (`Show`) — Desain

Tanggal: 2026-12-06. Fitur komponen UI reusable + kontrak backend navigasi lintas halaman detail Aset, 4 modul Transaksi, dan Pegawai.

## Tujuan

Memungkinkan pengguna berpindah langsung ke data **Sebelumnya** dan **Selanjutnya** di dalam halaman detail (`Show`) tanpa harus kembali ke halaman daftar (`Index`), sambil mengikuti filter, pencarian, dan urutan terakhir dari daftar serta menjaga isolasi hak akses RBAC.

## Keputusan (disetujui pengguna)

- **Urutan & konteks:** Mengikuti filter, pencarian, dan urutan terakhir dari halaman `Index` melalui parameter query URL (Pendekatan 1: stateless & aman multi-tab). Jika dibuka langsung tanpa parameter (mis. dari scan QR, notifikasi, bookmark, atau redirect setelah `Create`), fallback otomatis ke urutan default modul dalam scope akses user.
- **Cakupan halaman (6 halaman `Show`):**
  1. `Assets/Show` (Data Aset)
  2. `Penerimaan/Show` (Penerimaan Aset)
  3. `AssetMutations/Show` (Mutasi Aset)
  4. `AssetRequests/Show` (Permintaan Aset)
  5. `AssetReports/Show` (Lapor Rusak/Hilang)
  6. `Pegawai/Show` (Data Pegawai)
- **Penempatan UI:** Satu posisi konsisten di baris atas `PageHeader`, sejajar breadcrumb (kiri: breadcrumb, kanan: navigasi), terpisah dari deretan tombol aksi approval.
- **Detail UX yang aktif:**
  - Tombol `Sebelumnya` / `Selanjutnya` (`secondary`, ukuran `xs`) dengan status disabled pada posisi pertama/terakhir.
  - Indikator posisi di tengah (`3 / 42`, font `tabular-nums`).
  - Tooltip saat hover menampilkan judul/nomor item tujuan (mis. `Sebelumnya` + `A.C. Split`).
  - Breadcrumb daftar (serta tombol `Kembali` di `AssetMutations/Show`) memakai `backUrl` yang mempertahankan filter & menghitung halaman `Index` sesuai posisi item saat ini.

## Arsitektur Backend

### 1. Shared Helper `App\Support\RecordNavigator`

Kelas stateless yang menyatu dengan helper eksisting (`App\Support\ListSort` dan `App\Support\PerPage`):

```php
final class RecordNavigator
{
    /**
     * @param  Builder<Model>  $filteredQuery    Query ter-scope + ter-filter + ter-urut (sama persis dengan Index)
     * @param  Builder<Model>  $fallbackQuery    Query ter-scope + urutan default tanpa filter
     * @param  int             $currentId        ID record yang sedang ditampilkan
     * @param  string          $showRoute        Nama route detail (mis. 'assets.show')
     * @param  string          $indexRoute       Nama route daftar (mis. 'assets.index')
     * @param  array<string, scalar> $activeQuery Parameter query ter-whitelist yang sedang aktif (non-kosong)
     * @param  string          $labelColumn      Kolom teks untuk tooltip (mis. 'nama_aset')
     * @param  string          $labelPrefix      Opsional awalan label (mis. '#' untuk nomor transaksi)
     * @param  int             $perPage          Jumlah item per halaman aktif untuk kalkulasi halaman backUrl
     * @param  int             $defaultPerPage   Nilai default per_page modul agar tidak ditempel ke URL bila default
     * @return array{
     *     prev: array{url: string, label: string}|null,
     *     next: array{url: string, label: string}|null,
     *     position: int,
     *     total: int,
     *     backUrl: string
     * }
     */
    public static function resolve(
        Builder $filteredQuery,
        Builder $fallbackQuery,
        int $currentId,
        string $showRoute,
        string $indexRoute,
        array $activeQuery,
        string $labelColumn,
        string $labelPrefix = '',
        int $perPage = 15,
        int $defaultPerPage = 15,
    ): array
}
```

#### Algoritma Resolusi
1. **Sanitasi `activeQuery`:** Pertahankan hanya key whitelist dengan nilai scalar non-kosong (`null`, `''`, array, dan key `page` dibuang). Hapus juga `per_page` jika nilainya sama dengan `$defaultPerPage` modul (`15` untuk 5 modul server-paginated, `12` untuk `Pegawai`) agar URL `Show` & `backUrl` tetap bersih (`/assets/42`, `/assets`) saat tidak ada filter/pengaturan khusus yang aktif.
2. **Ambil urutan ID ter-scope:** Clone `$filteredQuery` tanpa relasi `with(...)`, lalu jalankan `$ids = $baseQuery->pluck("{$table}.id")->all()`. Pendekatan ini 100% agnostik SQLite (tes) maupun MySQL/PostgreSQL (produksi) dan aman untuk multi-column sort (`nama_aset, kode_barang, nomor_register` atau `tanggal_*, id`).
3. **Cari indeks `$currentId`:** `$index = array_search($currentId, $ids, true)`.
4. **Fallback bila `$index === false`** (mis. user meng-approve transaksi pada `?status=pending` sehingga record keluar dari filter aktif):
   - Jika `$activeQuery` tidak kosong, jalankan langkah 2–3 sekali lagi memakai `$fallbackQuery` (unfiltered, tetap ter-scope RBAC) dan kosongkan `$navQuery` untuk link `prev`/`next` (karena filter lama sudah tidak berlaku untuk record ini).
   - `backUrl` tetap mempertahankan filter asal (`$backQuery`, tanpa `page`) agar user bisa langsung kembali ke daftar berfilter sebelumnya.
   - Jika setelah fallback `$index` tetap `false` (mis. approver sementara hasil *reassign* yang tidak tercantum di daftar `Index`), kembalikan:
     `['prev' => null, 'next' => null, 'position' => 0, 'total' => 0, 'backUrl' => route($indexRoute, $backQuery)]`.
5. **Ambil label tetangga:** Ambil `$prevId = $ids[$index - 1] ?? null` dan `$nextId = $ids[$index + 1] ?? null`. Jika salah satu tidak `null`, lakukan 1 query kecil `whereIn('id', $neighborIds)->pluck($labelColumn, 'id')`. Bentuk label `"{$labelPrefix}{$rawLabel}"`.
6. **Bangun URL & `backUrl`:**
   - `prev.url`: `route($showRoute, [$prevId, ...$navQuery])` (jika `$navQuery` kosong, URL bersih tanpa `?`).
   - `next.url`: `route($showRoute, [$nextId, ...$navQuery])`.
   - `backUrl`: jika `$usedFallback` adalah `false`, hitung `$targetPage = intdiv($index, max(1, $perPage)) + 1`; tambahkan `'page' => $targetPage` ke `$backQuery` hanya bila `$targetPage > 1`. Kembalikan `route($indexRoute, $backQuery)`.

### 2. Single Source of Truth Query Builder pada 6 Modul

Setiap modul memakai **satu** method builder yang sama antara `index()` dan `show()` agar filter, sort, dan aturan RBAC tidak pernah terduplikasi:

| Modul | Controller / Repository | Label Tooltip | Whitelist Query Params | `per_page` |
|---|---|---|---|---|
| **Aset** | `AssetController` + `AssetRepositoryInterface::queryVisibleTo()` (sudah ada) | `nama_aset` | `search`, `category_id`, `unit_id`, `kondisi`, `urut`, `per_page` | `PerPage::resolve($request)` (default 15) |
| **Penerimaan** | `PenerimaanAsetController::visibleQuery(User, array)` (ekstrak dari `index()`) | `#no_berita_acara` | `search`, `status`, `dari`, `sampai`, `urut`, `per_page` | `PerPage::resolve($request)` (default 15) |
| **Mutasi** | `AssetMutationController` + `AssetMutationRepository::queryForUser(User, array)` (ekstrak dari `paginateForUser()`) | `#nomor_mutasi` | `search`, `jenis`, `status`, `urut`, `per_page` | `PerPage::resolve($request)` (default 15) |
| **Permintaan** | `AssetRequestController::visibleQuery(User, array)` (ekstrak dari `index()`) | `#nomor_permohonan` | `search`, `status`, `jenis`, `menunggu_pemenuhan`, `urut`, `per_page` | `PerPage::resolve($request)` (default 15) |
| **Lapor Rusak/Hilang** | `AssetReportController::visibleQuery(User, array)` (ekstrak dari `index()`) | `#nomor_laporan` | `search`, `status`, `jenis`, `urut`, `per_page` | `PerPage::resolve($request)` (default 15) |
| **Pegawai** | `PegawaiController` + `PegawaiRepositoryInterface::queryVisibleTo(User, array)` (baru; filter `search`, `status`, `unit_id`, sort `nama ASC, id ASC`) | `nama` | `search`, `status`, `unit_id`, `per_page` | whitelist `[6, 12, 24, 48]`, default 12 |

> Catatan `Pegawai`: `queryVisibleTo(User $user, array $filters)` menerapkan filter `search` (`nama` atau `nip` dengan `LIKE`), `status` (`status_kepegawaian` = `pns`/`pppk`), dan `unit_id` (sama persis dengan logika filter di `Pegawai/Index.tsx`), serta urutan `orderBy('nama')->orderBy('id')`. `listVisibleTo(User $user)` memanggil `queryVisibleTo($user, [])->with(['unit', 'user'])->get()` sehingga `Pegawai/Index` tetap mempertahankan UX filter instan di sisi klien sementara `PegawaiController::show()` selalu sinkron 100% dengan daftar di `Index`.

## Desain Frontend & Komponen UI

### 1. Tipe Data (`resources/js/types/index.d.ts`)

```ts
export interface RecordNavigationItem {
    url: string;
    label: string;
}

export interface RecordNavigation {
    prev: RecordNavigationItem | null;
    next: RecordNavigationItem | null;
    position: number;
    total: number;
    backUrl: string;
}
```

### 2. Helper URL (`resources/js/lib/navigation.ts`)

```ts
export function showHref(
    routeName: string,
    id: number | string,
    query?: Record<string, string | number | boolean | null | undefined>,
    defaultPerPage = 15,
): string
```
- Menyaring nilai kosong (`''`, `null`, `undefined`, `false`, `'all'`), membuang `page`, serta membuang `per_page` jika nilainya sama dengan `defaultPerPage` (`15` atau `12` untuk `Pegawai`) sehingga link dari daftar tanpa filter tetap menghasilkan URL bersih (`/assets/42`).
- Dipasang pada **8 titik link `.show`** di ke-6 halaman `Index.tsx` (`Assets`, `Penerimaan`, `AssetMutations`, `AssetRequests`, `AssetReports`, `Pegawai`).

### 3. Komponen `RecordNavigation` (`resources/js/Components/RecordNavigation.tsx`)

- **Render guard:** Jika `!navigation || navigation.total < 1`, return `null`.
- **Struktur:**
  ```text
  [ ‹ Sebelumnya ]   3 / 42   [ Selanjutnya › ]
  ```
- **Kontainer:** `<nav aria-label="Navigasi antar data" className="inline-flex shrink-0 items-center gap-1.5 print:hidden">`.
- **Tombol Sebelumnya / Selanjutnya:**
  - Memakai `<Button color="secondary" size="xs">` + `ChevronLeft` / `ChevronRight` (`@untitledui/icons`).
  - Teks dibungkus `<span className="hidden sm:inline">Sebelumnya</span>` / `Selanjutnya` agar ringkas di layar mobile (`< sm`) dan penuh di `sm+`.
  - Selalu menyertakan `aria-label` deskriptif (mis. `Sebelumnya: A.C. Split` atau `Tidak ada data sebelumnya`).
  - Saat target ada: dibungkus `<Tooltip title="Sebelumnya" description={navigation.prev.label} placement="bottom" arrow delay={250}>` dan memakai `href={navigation.prev.url}` (otomatis SPA via `RouterProvider` di `app.tsx`).
  - Saat target `null`: render `<Button color="secondary" size="xs" isDisabled ...>` tanpa `href` dan tanpa `Tooltip` tujuan.
- **Indikator posisi:** `<span className="min-w-[3.25rem] text-center text-xs font-medium tabular-nums text-slate-500" aria-live="polite">{navigation.position} / {navigation.total}</span>`.

### 4. Integrasi `PageHeader` (`resources/js/Components/PageHeader.tsx`)

- Tambah prop opsional `navigation?: RecordNavigation | null`.
- Susunan 2 baris:
  - **Baris 1:** `<div className="mb-1 flex flex-wrap items-center justify-between gap-2">` memuat `<nav aria-label="Breadcrumb">` di kiri dan `<RecordNavigation navigation={navigation} />` di kanan.
  - **Baris 2:** `<div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">` memuat `<h1> + badges` di kiri dan `actions` di kanan (sama seperti struktur sekarang).
- Ke-6 halaman `Show` meneruskan `navigation={navigation}` ke `PageHeader` dan menggunakan `navigation.backUrl` untuk href breadcrumb daftar (serta tombol `Kembali` pada `AssetMutations/Show.tsx`).

### 5. Penyelarasan `Pegawai/Index.tsx` & Reset State Halaman `Show`

- **`Pegawai/Index.tsx`:** Membaca query string awal (`search`, `status`, `unit_id`, `per_page`, `page`) saat mount untuk inisialisasi state filter/halaman, dan memperbarui query string secara ringan via `window.history.replaceState` setiap kali filter/halaman berubah (tanpa round-trip server tambahan), sehingga breadcrumb `Data Pegawai` dan tombol Back browser mengembalikan filter & halaman yang tepat.
- **Reset state lokal di `Show`:** Karena Inertia me-reuse instance komponen halaman saat navigasi `Show` → `Show` pada modul yang sama, ke-6 komponen halaman `Show` membungkus konten internalnya dalam sub-komponen ber-`key={record.id}` (mis. `<AssetShowContent key={asset.id} ... />`) sehingga seluruh state lokal (`activePhoto`, modal terbuka, form modal, pilihan aset) otomatis reset bersih saat pindah record tanpa `setState` di dalam `useEffect` (mematuhi aturan React 19 / ESLint `react-hooks`).

## Keamanan & Edge Cases

1. **Otorisasi tetap utama:** `Gate::authorize('view', $model)` selalu berjalan sebelum `RecordNavigator::resolve()`.
2. **Isolasi unit/RBAC:** `prev`, `next`, `total`, dan tooltip tidak pernah keluar dari query builder ter-scope user (termasuk bila user memanipulasi `?unit_id=...` di URL).
3. **Filter stale setelah aksi approve/reject/edit:** Fallback otomatis ke query default ter-scope RBAC agar tombol `prev`/`next` tetap berfungsi sementara `backUrl` tetap mengembalikan user ke daftar berfilter asal.
4. **Record di luar daftar `Index` (mis. approver sementara hasil *reassign*):** `total = 0` → komponen sembunyi tanpa error.
5. **Query parameter sanitasi:** Hanya parameter whitelist modul yang dibaca; nilai scalar-only (abaikan array/objek/parameter tak dikenal).

## Pengujian & Verifikasi

- **Unit/Service Tests (`tests/Feature/RecordNavigatorTest.php`):**
  - Posisi pertama (`prev = null`), tengah, terakhir (`next = null`), tunggal (`1 / 1`).
  - Fallback ke query default saat `$currentId` tidak ada dalam hasil berfilter + `backUrl` mempertahankan filter asal.
  - Fallback aman (`total = 0`) saat `$currentId` tidak ditemukan di keduanya.
  - Kalkulasi `page` pada `backUrl` lintas batas halaman (`per_page = 15`, posisi 18 → `page=2`; posisi 3 → tanpa `page`).
  - Parameter asing di luar whitelist dibuang dan tidak diteruskan.
- **Feature Tests 6 Modul (`tests/Feature/RecordNavigationTest.php`):**
  - Memverifikasi prop Inertia `navigation` (`prev`, `next`, `position`, `total`, `backUrl`) pada `Assets`, `Penerimaan`, `AssetMutations`, `AssetRequests`, `AssetReports`, dan `Pegawai`.
  - Memverifikasi urutan mengikuti filter & `urut` query string, serta fallback default saat dibuka langsung tanpa query.
  - Memverifikasi isolasi RBAC (`admin_kelurahan` tidak melihat data kelurahan lain pada `prev`/`next`/`total`, termasuk dengan manipulasi `?unit_id=...`).
  - Memverifikasi skenario approve transaksi dari halaman `Show` berfilter `?status=pending` (fallback lancar, `backUrl` tetap membawa `status=pending`).
- **Checks:** `vendor/bin/pint --dirty --format agent`, `npx eslint resources/js --rule 'prettier/prettier: off'`, `npm run build` (`tsc && vite build`), dan seluruh tes fitur terkait.

## Di luar cakupan

- Halaman `Users/Show` (Detail Akun User).
- Halaman `Edit` dan `Create`.
- Shortcut keyboard (`←` / `→`) dan Inertia hover `prefetch`.
- Bar navigasi tambahan di bagian bawah halaman.
