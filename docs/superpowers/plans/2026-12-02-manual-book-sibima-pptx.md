# Manual Book SIBIMA (PPTX Slidebook 16:9) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx`, a 61-slide 16:9 Civic Editorial Modern client manual book with real annotated screenshots from an isolated privacy-safe SIBIMA demo instance, native editable PowerPoint shapes/flowcharts/pins, and automated structural + visual PowerPoint QA.

**Architecture:** A privacy-safe `ManualBookDemoSeeder` populates an ephemeral SQLite database served by a temporary local Laravel server (`127.0.0.1:8099`). An isolated Node tooling folder (`scripts/manual-book/`) drives the already-installed local Chromium binary via `playwright-core` to capture sharp `@2x` PNG screenshots plus normalized UI element bounding boxes (`manifest.json`), then assembles all 61 slides through a modular 6-archetype `pptxgenjs` layout engine and verifies output structurally (OOXML zip audit) and visually (Microsoft PowerPoint COM export to temporary PNGs).

**Tech Stack:** Laravel 12 / PHP 8.5 (ephemeral SQLite + GD PNG generator + Pest), Node.js ESM (isolated `scripts/manual-book/`: `pptxgenjs`, `playwright-core`, `jszip`), Windows PowerShell + Microsoft PowerPoint COM (`POWERPNT.EXE`) for visual QA.

**Spec:** [2026-12-02-manual-book-sibima-pptx-design.md](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/docs/superpowers/specs/2026-12-02-manual-book-sibima-pptx-design.md)

## Global Constraints

- **Output file:** `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx` (versinya `.pptx` saja dulu; tanpa ekspor PDF deliverable).
- **Exact slide count:** 61 slide (Bagian Awal 1–5, Bab 1–11 slide 6–61).
- **Slide geometry:** 16:9 Widescreen (`13.333 × 7.500 in`), margin kiri/kanan `0.60 in`, header `y=0.25..0.95`, konten `y=1.12..6.95`, footer `y=7.05..7.38` (`Hal. XX / 61`); Slide 1 (Cover) dan Slide 61 (Penutup) tanpa header/footer standar.
- **Visual identity (Civic Editorial Modern):** `#0F173E` (Civic Navy), `#1E40AF` (Sapphire), `#DBEAFE` (Divider Tint), `#EFF6FF` (Soft Tint), `#FFFFFF` / `#F8FAFC` (Kanvas/Surface), `#E2E8F0` (Border), `#0F172A` / `#475569` / `#64748B` (Teks), Semantik (`#047857`/`#ECFDF5`, `#B45309`/`#FFFBEB`, `#B91C1C`/`#FEF2F2`, `#4B5563`/`#F3F4F6`). Tanpa gradien norak, tanpa *card inside card*, radius `0.06–0.08 in`.
- **Typography:** `Plus Jakarta Sans` (Cover `36 pt`, Divider No `54 pt`, Divider Title `26 pt`, Slide Title `20 pt`), `Inter` (Subtitle `11 pt`, Body `10.5 pt`, Table/Callout `9.5 pt`, Badge/Footer `8.5 pt`), `Consolas` (Kode BMD/Register/URL `9.5 pt`), dengan ruang napas text box ~10–12%.
- **4 Role Badges baku:** `Semua Peran`, `Admin Unit`, `Pimpinan / Approver`, `Super Admin`.
- **Bahasa & copy:** Bahasa Indonesia Semi-Formal Instruktif (kalimat aktif, label 100% sesuai UI SIBIMA). Placeholder editable resmi hanya pada Cover/Pengesahan/Penutup: `[Nama Camat Sagulung]`, `[NIP 19xxxxxxxxxxxxxxxx]`, `[Nama Kasubag Umum & Kepegawaian]`, `[Tanggal Pengesahan]`, `[https://sibima.sagulung.batam.go.id]`, dan kontak bantuan di Slide 61.
- **Native editability:** Seluruh pin nomor (`① ② ③`), kotak sorotan, flowchart, tabel, dan teks berupa native PowerPoint shapes (tidak dibakar ke PNG).
- **Zero app-dependency & zero dev-DB impact:** Jangan mengubah root `package.json`, `composer.json`, atau database MySQL lokal. Jangan membaca `docs/ABSENN STAF PNS DAN PPPK.xlsx`. Seluruh PHP yang ditambah/diubah wajib diformat dengan `vendor/bin/pint --dirty --format agent`.

---

## File Structure Overview

- Modify: `.gitignore` — ignore ephemeral tooling deps, screenshots, QA slide exports, and demo SQLite DB.
- Create: `database/seeders/ManualBookDemoSeeder.php` — synthetic Kecamatan Sagulung dataset (zero PII) + GD category illustrations.
- Create: `tests/Feature/ManualBookDemoSeederTest.php` — Pest feature test covering seeder completeness, workflow states, and PII safety.
- Create: `scripts/manual-book/package.json` — isolated Node ESM package (`pptxgenjs`, `playwright-core`, `jszip`).
- Create: `scripts/manual-book/capture.mjs` — ephemeral SQLite + temp Laravel server + Playwright Chromium capture + bounding-box `manifest.json`.
- Create: `scripts/manual-book/config/theme.mjs` — color tokens, fonts, 16:9 grid geometry, role badge presets.
- Create: `scripts/manual-book/lib/layout.mjs` — 6 slide archetype builders (A1–A6) + native annotation/callout/flowchart helpers.
- Create: `scripts/manual-book/content/part0-intro.mjs` — Slides 1–5 (Bagian Awal).
- Create: `scripts/manual-book/content/part1-core.mjs` — Slides 6–10 (Bab 1: Memulai & Antarmuka).
- Create: `scripts/manual-book/content/part2-master.mjs` — Slides 11–22 (Bab 2–3: Katalog Aset, QR, Kategori & Pegawai).
- Create: `scripts/manual-book/content/part3-transactions.mjs` — Slides 23–42 (Bab 4–7: Penerimaan, Mutasi, Permohonan, Lapor Rusak/Hilang, Kotak Persetujuan).
- Create: `scripts/manual-book/content/part4-reports-admin.mjs` — Slides 43–52 (Bab 8–9: Laporan Excel & Pengaturan Sistem).
- Create: `scripts/manual-book/content/part5-scenarios-faq.mjs` — Slides 53–61 (Bab 10–11: Skenario End-to-End, FAQ, Glosarium & Penutup).
- Create: `scripts/manual-book/build-pptx.mjs` — 61-slide orchestrator generating `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx`.
- Create: `scripts/manual-book/validate-pptx.mjs` — OOXML structural validator (61 slides, hyperlinks, media, placeholder check).
- Create: `scripts/manual-book/qa-export.ps1` — PowerPoint COM visual export helper for slide PNG inspection.

---

### Task 1: Privacy-Safe Synthetic Seeder (`ManualBookDemoSeeder`), `.gitignore`, & Pest Test

**Files:**
- Modify: `.gitignore`
- Create: `database/seeders/ManualBookDemoSeeder.php`
- Create: `tests/Feature/ManualBookDemoSeederTest.php`

**Interfaces:**
- Consumes: `RoleSeeder`, `PermissionSeeder`, `UnitSeeder`, `AssetCategorySeeder`, `WorkflowDefinitionSeeder`, `App\Services\ApprovalWorkflowService`, models (`Unit`, `User`, `Pegawai`, `Asset`, `AssetCategory`, `AssetPhoto`, `AssetHistory`, `BeritaAcaraPenerimaan`, `BeritaAcaraItem`, `AssetMutation`, `AssetMutationItem`, `AssetRequest`, `AssetReport`), enums (`Kondisi`, `AssetStatus`, `StatusKepegawaian`, `BeritaAcaraStatus`, `MutationType`, `MutationStatus`, `AssetRequestType`, `AssetRequestStatus`, `AssetReportType`, `AssetReportStatus`).
- Produces: Artisan seeder `php artisan db:seed --class=ManualBookDemoSeeder` with 6 deterministic demo logins (`password`: `sibima-demo-2026`):
  - `superadmin@sagulung.example.go.id` (`super-admin`)
  - `kasubag@sagulung.example.go.id` (`kasubag`)
  - `camat@sagulung.example.go.id` (`camat`)
  - `admin.kecamatan@sagulung.example.go.id` (`admin_kecamatan`)
  - `admin.tembesi@sagulung.example.go.id` (`admin_kelurahan`, Kelurahan Tembesi)
  - `lurah.tembesi@sagulung.example.go.id` (`lurah`, Kelurahan Tembesi)
  Plus deterministic primary sample IDs printed/queryable for `capture.mjs` (at least 1 approved & 1 pending/draft record per transaction module, 28 assets across all 7 units & 4 conditions, GD PNG photos in `storage/app/public/manual-book-demo/`, notifications, and `activity_log` entries with `old`/`attributes` diff).

- [ ] **Step 1: Update `.gitignore` to ignore manual-book ephemeral artifacts**

Append to `.gitignore`:

```gitignore
# Manual book generator ephemeral artifacts
/scripts/manual-book/node_modules/
/scripts/manual-book/screenshots/
/scripts/manual-book/qa-slides/
/storage/app/manual-book-demo.sqlite
/storage/app/public/manual-book-demo/
```

- [ ] **Step 2: Create the failing Pest test `tests/Feature/ManualBookDemoSeederTest.php`**

Run `php artisan make:test --pest ManualBookDemoSeederTest --no-interaction`, then write:

```php
<?php

use App\Enums\ApprovalStatus;
use App\Enums\Kondisi;
use App\Models\ApprovalRequest;
use App\Models\Asset;
use App\Models\AssetMutation;
use App\Models\AssetReport;
use App\Models\AssetRequest;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Pegawai;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ManualBookDemoSeeder;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

test('manual book demo seeder populates privacy-safe realistic dataset across all modules', function () {
    Storage::fake('public');

    $this->seed(ManualBookDemoSeeder::class);

    // 7 official units & 6 demo role accounts
    expect(Unit::count())->toBe(7);
    expect(User::where('email', 'like', '%@sagulung.example.go.id')->count())->toBe(6);

    // Synthetic staff across units, zero blank NIP on PNS
    expect(Pegawai::count())->toBeGreaterThanOrEqual(18);
    expect(Pegawai::where('email_dinas', 'not like', '%@sagulung.example.go.id')->count())->toBe(0);

    // 28 assets spanning all 7 units and all 4 conditions with generated photos & histories
    expect(Asset::count())->toBe(28);
    expect(Asset::distinct('unit_id')->count('unit_id'))->toBe(7);
    foreach (Kondisi::cases() as $kondisi) {
        expect(Asset::where('kondisi', $kondisi)->count())->toBeGreaterThan(0);
    }

    $sampleAsset = Asset::with(['photos', 'histories'])->firstOrFail();
    expect($sampleAsset->photos->count())->toBeGreaterThan(0);
    expect($sampleAsset->histories->count())->toBeGreaterThan(0);
    Storage::disk('public')->assertExists($sampleAsset->photos->first()->path);

    // Transactions & pending approvals for approval inbox screenshots
    expect(BeritaAcaraPenerimaan::count())->toBeGreaterThanOrEqual(3);
    expect(AssetMutation::count())->toBeGreaterThanOrEqual(4);
    expect(AssetRequest::count())->toBeGreaterThanOrEqual(3);
    expect(AssetReport::count())->toBeGreaterThanOrEqual(2);
    expect(ApprovalRequest::where('status', ApprovalStatus::Pending)->count())->toBeGreaterThanOrEqual(4);

    // Activity logs with real diff properties for DiffInspectorModal screenshot
    expect(Activity::where('event', 'updated')->count())->toBeGreaterThan(0);

    // Unread notifications for header & notification center screenshots
    $camat = User::where('email', 'camat@sagulung.example.go.id')->firstOrFail();
    expect($camat->unreadNotifications()->count())->toBeGreaterThan(0);
});
```

- [ ] **Step 3: Run the Pest test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManualBookDemoSeederTest.php`
Expected: FAIL (`Class "Database\Seeders\ManualBookDemoSeeder" not found`).

- [ ] **Step 4: Implement `database/seeders/ManualBookDemoSeeder.php`**

Create `database/seeders/ManualBookDemoSeeder.php` with strict PHP 8.5 typing, calling `RoleSeeder`, `PermissionSeeder`, `UnitSeeder`, `AssetCategorySeeder`, `WorkflowDefinitionSeeder`, then creating:
1. 6 demo users (`@sagulung.example.go.id`, password `sibima-demo-2026`, verified & active, single role each via `syncRoles`).
2. 18 fictional staff (`Pegawai`) spread across Kecamatan Sagulung (6) and all 6 Kelurahan (2 each), with dummy 18-digit NIPs (`197805142005011001`..`199408122022032018`), realistic titles (`Camat Sagulung`, `Kasubag Umum & Kepegawaian`, `Pengurus Barang Kecamatan`, `Lurah Tembesi`, `Pengurus Barang Kelurahan`, etc.), linked `user_id` for the 5 operational role users, and `email_dinas` ending in `@sagulung.example.go.id`.
3. 6 clean category illustration PNGs (`640×480`) generated with PHP GD (`imagecreatetruecolor`, Civic Navy/Sapphire/Slate clean geometric card with category badge label — zero external HTTP calls) saved to `Storage::disk('public')->put("manual-book-demo/{$slug}.png", ...)` and attached to assets as `AssetPhoto`.
4. 28 realistic BMD assets across all 7 units and multiple subcategories from `AssetCategorySeeder` (Laptop, PC, AC Split, Motor Operasional, Mobil Dinas, Printer, Lemari Arsip, Meja Kerja, Kursi Kerja, Kamera Video, Dispenser, dll.), with realistic Rupiah `nilai_perolehan` / `nilai_buku`, `tanggal_perolehan` across 2022–2026, covering all 4 `Kondisi` (`Baik` ~20, `RusakRingan` ~4, `RusakBerat` ~2, `Hilang` ~2), plus initial `AssetHistory` entries (and extra mutation/condition history entries on the first featured asset so Detail Aset timeline looks rich!).
5. Transactions via `ApprovalWorkflowService` (while acting as submitter/approver via `auth()->login(...)` so Spatie `activity_log` records real `causer_id`!):
   - **Berita Acara Penerimaan (3):**
     - `BA-PENERIMAAN/2026/001`: Submitted & fully approved (Kasubag → Camat) — generates official assets!
     - `BA-PENERIMAAN/2026/002`: Submitted, Step 1 approved by Kasubag, currently **Pending Camat** (appears in Camat's Kotak Persetujuan!).
     - `BA-PENERIMAAN/2026/003`: **Draft** (Admin Kecamatan can edit/delete/submit).
   - **Mutasi Aset (4):**
     - `MUT/2026/001` (`kec_ke_kel` Kecamatan → Kelurahan Tembesi): Submitted & fully approved across all 4 steps (gives rich history + Laporan Mutasi data).
     - `MUT/2026/002` (`kec_ke_kel` Kecamatan → Kelurahan Sungai Binti): **Pending Kasubag** (asset locked `dalam_proses`, appears in Kasubag Kotak Persetujuan!).
     - `MUT/2026/003` (`internal` Kelurahan Tembesi): **Pending Lurah Tembesi** (appears in Lurah Kotak Persetujuan!).
     - `MUT/2026/004` (`pengembalian` Kelurahan Tembesi): Submitted & approved by Lurah Tembesi.
   - **Permohonan Aset (3):**
     - `REQ/2026/001` (`pegawai`, Kecamatan): Submitted & approved by Camat, marked `fulfilled` (`fulfilled_by`, `fulfilled_at`).
     - `REQ/2026/002` (`unit`, Kelurahan Tembesi — 3 unit Laptop): Submitted & approved by Kasubag, status `approved` (Menunggu Pemenuhan — shows the **Penuhi / Tutup** actions!).
     - `REQ/2026/003` (`pegawai`, Kelurahan Tembesi): **Pending Lurah Tembesi**.
   - **Lapor Rusak / Hilang (2):**
     - `LAP/2026/001` (`rusak`, `rusak_ringan`, Kecamatan): Submitted & approved by Camat (updates asset condition & appears in Laporan Rusak & Hilang).
     - `LAP/2026/002` (`hilang`, `hilang`, Kelurahan Tembesi): **Pending Lurah Tembesi**.
6. Perform 2 explicit `Asset` & `Pegawai` attribute updates while logged in as `admin_kecamatan` and `super-admin` so `activity_log` contains crisp `updated` diff rows (e.g., `nilai_buku`, `merk_type`, `jabatan`) ready for the `DiffInspectorModal` screenshot.
7. Clear auth session (`auth()->logout()`) at the end of `run()`.

*(Keep exact count of `Asset` at 28: create 26 base assets before running `BA-PENERIMAAN/2026/001` with 2 unit items so the approved Berita Acara brings the exact total to 28 assets!)*

- [ ] **Step 5: Run Pest test and Pint formatter**

Run:
```powershell
php artisan test --compact tests/Feature/ManualBookDemoSeederTest.php
vendor/bin/pint --dirty --format agent
```
Expected: `ManualBookDemoSeederTest` PASS (1 passed), Pint clean.

- [ ] **Step 6: Commit Task 1**

```powershell
git add .gitignore database/seeders/ManualBookDemoSeeder.php tests/Feature/ManualBookDemoSeederTest.php
git commit -m "feat(manual-book): add privacy-safe demo seeder and test for screenshots"
```

---

### Task 2: Isolated Tooling Package & Automated Screenshot Capture Pipeline (`capture.mjs`)

**Files:**
- Create: `scripts/manual-book/package.json`
- Create: `scripts/manual-book/capture.mjs`

**Interfaces:**
- Consumes: `ManualBookDemoSeeder` (Task 1), Vite built assets in `public/build/manifest.json`, Chromium at `%LOCALAPPDATA%\ms-playwright\chromium-1248\chrome-win64\chrome.exe` (resolved dynamically by scanning `%LOCALAPPDATA%\ms-playwright\chromium-*\chrome-win*\chrome.exe`).
- Produces:
  - Isolated `npm install` inside `scripts/manual-book/` (`pptxgenjs`, `playwright-core`, `jszip`) — zero changes to root `package.json`.
  - `scripts/manual-book/screenshots/*.png` (36 high-DPI `@2x` PNGs: `1440×900` desktop + `390×844` mobile for Scan QR).
  - `scripts/manual-book/screenshots/manifest.json` structured as:
    ```json
    {
      "generatedAt": "2026-12-02T...",
      "shots": {
        "login": {
          "file": "login.png",
          "width": 1440,
          "height": 900,
          "targets": {
            "email": { "nx": 0.65, "ny": 0.42, "nw": 0.25, "nh": 0.05 },
            "password": { "nx": 0.65, "ny": 0.54, "nw": 0.25, "nh": 0.05 }
          }
        }
      }
    }
    ```
    where every `nx, ny, nw, nh` is normalized `0..1` relative to the captured viewport, allowing `layout.mjs` to position native PowerPoint callout pins accurately on the real UI buttons/fields.

- [ ] **Step 1: Create `scripts/manual-book/package.json` and install dependencies**

Create `scripts/manual-book/package.json`:

```json
{
  "name": "sibima-manual-book-generator",
  "version": "1.0.0",
  "private": true,
  "type": "module",
  "scripts": {
    "capture": "node capture.mjs",
    "build": "node build-pptx.mjs",
    "validate": "node validate-pptx.mjs",
    "all": "node capture.mjs && node build-pptx.mjs && node validate-pptx.mjs"
  },
  "dependencies": {
    "jszip": "^3.10.1",
    "playwright-core": "^1.52.0",
    "pptxgenjs": "^3.12.0"
  }
}
```

Run: `npm --prefix scripts/manual-book install`
Expected: `scripts/manual-book/node_modules` installed cleanly; root `package.json` and `package-lock.json` untouched (`git status --short` shows only `scripts/manual-book/`).

- [ ] **Step 2: Write `scripts/manual-book/capture.mjs`**

Implement `scripts/manual-book/capture.mjs` with these exact responsibilities:
1. **Locate local Chromium executable**: search `path.join(process.env.LOCALAPPDATA, 'ms-playwright')` for `chromium-*/chrome-win64/chrome.exe` (or `chrome-win/chrome.exe`); throw clear error if not found.
2. **Prepare ephemeral SQLite DB**:
   - Create fresh empty `storage/app/manual-book-demo.sqlite`.
   - Run `php artisan migrate:fresh --force --no-interaction` and `php artisan db:seed --class=ManualBookDemoSeeder --force --no-interaction` with env overrides:
     `DB_CONNECTION=sqlite`, `DB_DATABASE=<abs path to manual-book-demo.sqlite>`, `DB_URL=`, `SESSION_DRIVER=file`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `APP_URL=http://127.0.0.1:8099`.
   - Query seeded record IDs via a single `php artisan tinker --execute` JSON printout (with the same SQLite env) to get exact IDs for: `featuredAssetId`, `featuredPegawaiId`, `draftPenerimaanId`, `pendingPenerimaanId`, `pendingMutationId`, `approvedRequestId`, `pendingReportId`, `editableUserId`, `editableRoleId`, `workflowId`.
3. **Start ephemeral Laravel server**:
   - Spawn `php artisan serve --host=127.0.0.1 --port=8099 --no-reload` with the same SQLite env.
   - Poll `http://127.0.0.1:8099/login` until HTTP 200 (timeout 20s).
   - Wrap capture in `try { ... } finally { kill server; remove manual-book-demo.sqlite; }`.
4. **Capture all 36 shots cleanly** (`deviceScaleFactor: 2`, disable CSS animations/transitions for crisp static renders, wait for `networkidle` + fonts + ApexCharts SVG settle `600ms`):
   - `login` (`/login`, guest) — targets: `email`, `password`, `forgot`, `submit`
   - `layout-shell` (`/dashboard`, `super-admin`) — targets: `sidebar`, `topbar`, `notif`, `profile`
   - `dashboard-camat` (`/dashboard`, `camat`) — targets: `pendingBanner`, `kpiRow`, `charts`, `recentTable`
   - `profile` (`/profile`, `camat`) — targets: `photo`, `details`, `password`, `sessions`
   - `notifikasi` (`/notifikasi`, `camat`) — targets: `markAll`, `list`
   - `assets-index` (`/assets`, `camat`) — targets: `search`, `filters`, `table`, `pagination`
   - `assets-create` (`/assets/create`, `admin_kecamatan`) — targets: `category`, `kodeBmd`, `nilai`, `photos`, `submit`
   - `assets-show` (`/assets/{featuredAssetId}`, `camat`) — targets: `printLabel`, `gallery`, `info`, `history`
   - `assets-edit` (`/assets/{featuredAssetId}/edit`, `admin_kecamatan`) — targets: `editableFields`, `lockedInfo`, `submit`
   - `assets-label` (`/assets/labels?ids[]={featuredAssetId}` or via clicking "Cetak Label" on detail page, `admin_kecamatan`) — targets: `qrCode`, `header`, `meta`, `printBtn`
   - `scan-desktop` (`/scan`, `admin_kecamatan`, grant camera permission or stub media stream preview state gracefully) — targets: `cameraBox`, `controls`
   - `scan-mobile` (`/scan`, `admin_kecamatan`, viewport `390×844 @2x`) — targets: `cameraBox`
   - `import-aset` (`/import/aset`, `admin_kecamatan`) — targets: `templateBtn`, `uploadZone`, `history`
   - `categories-index` (`/asset-categories`, `kasubag`) — targets: `addBtn`, `treeTable`, `actions`
   - `pegawai-index` (`/pegawais`, `kasubag`) — targets: `addBtn`, `search`, `table`
   - `pegawai-show` (`/pegawais/{featuredPegawaiId}`, `kasubag`) — targets: `createUserBtn`, `profileCard`, `heldAssets`
   - `penerimaan-create` (`/penerimaan-aset/create`, `admin_kecamatan`) — targets: `docFields`, `itemsTable`, `draftBtn`, `submitBtn`
   - `penerimaan-show` (`/penerimaan-aset/{pendingPenerimaanId}`, `camat`) — targets: `statusBadge`, `itemsTable`, `approvalSteps`, `actionPanel`
   - `mutasi-create` (`/asset-mutations/create`, `admin_kecamatan`) — targets: `jenisSelect`, `pickAssetBtn`, `destination`, `submitBtn`
   - `mutasi-modal` (`/asset-mutations/create` after clicking "Pilih Aset" to open `AssetSelectModal`, `admin_kecamatan`) — targets: `modalSearch`, `modalCheckboxes`, `modalConfirm`
   - `mutasi-show` (`/asset-mutations/{pendingMutationId}`, `kasubag`) — targets: `headerStatus`, `assetList`, `approvalSteps`
   - `requests-index` (`/asset-requests`, `camat`) — targets: `filterBar`, `table`
   - `requests-create` (`/asset-requests/create`, `admin_kelurahan`) — targets: `jenisRadio`, `categoryField`, `keterangan`, `submitBtn`
   - `requests-show` (`/asset-requests/{approvedRequestId}`, `kasubag`) — targets: `requestInfo`, `fulfillBtn`, `closeBtn`
   - `reports-index` (`/asset-reports`, `camat`) — targets: `filterBar`, `table`
   - `reports-create` (`/asset-reports/create`, `admin_kelurahan`) — targets: `pickAssetBtn`, `jenisRadio`, `kondisiSelect`, `kronologi`, `submitBtn`
   - `persetujuan-index` (`/persetujuan`, `camat`) — targets: `sidebarBadge`, `filterTabs`, `inboxTable`
   - `persetujuan-action` (`/penerimaan-aset/{pendingPenerimaanId}`, `camat` scrolled to approval action card) — targets: `noteInput`, `approveBtn`, `rejectBtn`
   - `persetujuan-cancel-reassign` (`/asset-mutations/{pendingMutationId}`, `super-admin` showing Reassign button + inset of submitter's Cancel button) — targets: `reassignBtn`, `stepsCard`
   - `laporan-aset` (`/laporan-aset`, `camat`) — targets: `filterBar`, `downloadBtn`, `kpiCharts`, `tables`
   - `laporan-mutasi` (`/laporan-mutasi`, `camat`) — targets: `filterBar`, `downloadBtn`, `kpiCharts`
   - `laporan-rusak-hilang` (`/laporan-rusak-hilang`, `camat`) — targets: `filterBar`, `downloadBtn`, `kpiCharts`
   - `users-index` (`/pengaturan/users`, `super-admin`) — targets: `search`, `table`
   - `users-edit` (`/pengaturan/users/{editableUserId}/edit`, `super-admin`) — targets: `roleSelect`, `scopeOverride`, `directPerms`, `saveBtn`
   - `roles-edit` (`/pengaturan/roles/{editableRoleId}/edit`, `super-admin`) — targets: `roleMeta`, `scopeField`, `permMatrix`, `saveBtn`
   - `workflow-edit` (`/pengaturan/alur/{workflowId}/edit`, `super-admin`) — targets: `stepsList`, `approverType`, `resetBtn`, `saveBtn`
   - `activity-logs` (`/pengaturan/log-aktivitas`, `super-admin`) — targets: `filterBar`, `logTable`, `inspectBtn`
   - `activity-logs-diff` (`/pengaturan/log-aktivitas` after clicking Diff Inspector button on an `updated` row, `super-admin`) — targets: `diffModal`

5. **Helper `measureTargets(page, selectorsMap)`**: For each target key, evaluate the first visible locator's `boundingBox()` and convert to `{ nx, ny, nw, nh }` clamped to `[0, 1]` relative to viewport `(1440, 900)`; fall back cleanly to `null` if not visible and log warning.
6. Write `scripts/manual-book/screenshots/manifest.json` with all shot metadata and target bounding boxes.

- [ ] **Step 3: Execute capture pipeline and verify output**

Run: `npm --prefix scripts/manual-book run capture`
Expected:
- Server starts & shuts down cleanly, `storage/app/manual-book-demo.sqlite` deleted after capture.
- `scripts/manual-book/screenshots/manifest.json` exists with all 38 shot keys and valid non-zero PNG files (`> 20 KB` each).
- Zero uncaught Playwright errors and zero HTTP 403/500 pages (verify each page's `<title>` does not contain `403`, `404`, or `500` inside `capture.mjs`!).

- [ ] **Step 4: Spot-check 3 captured screenshots visually via `read_file`**

Inspect `dashboard-camat.png`, `assets-index.png`, and `activity-logs-diff.png` to confirm crisp typography, populated charts, valid GD asset photos, and zero real PII.

- [ ] **Step 5: Commit Task 2**

```powershell
git add scripts/manual-book/package.json scripts/manual-book/package-lock.json scripts/manual-book/capture.mjs
git commit -m "feat(manual-book): add isolated Playwright screenshot capture pipeline"
```

---

### Task 3: PPTX Theme Tokens (`config/theme.mjs`) & 6-Archetype Layout Engine (`lib/layout.mjs`)

**Files:**
- Create: `scripts/manual-book/config/theme.mjs`
- Create: `scripts/manual-book/lib/layout.mjs`

**Interfaces:**
- Consumes: `pptxgenjs`, `docs/Lambang_Kota_Batam.png`, `scripts/manual-book/screenshots/manifest.json` (image paths + normalized target boxes).
- Produces:
  - `config/theme.mjs` exports: `TOTAL_SLIDES` (`61`), `SLIDE_W` (`13.333`), `SLIDE_H` (`7.5`), `MARGIN_X` (`0.60`), `COLORS`, `FONTS`, `ROLE_BADGES`, `ASSETS_PATH`.
  - `lib/layout.mjs` exports:
    - `createDeck()` → configured `PptxGenJS` instance (`LAYOUT_WIDE` 16:9, title/author/company metadata, plus tracked `deckSlideCount` incremented by every archetype helper)
    - `getSlideCount(pptx)` → returns exact count of slides added via layout helpers (independent of `pptxgenjs` internals)
    - `addCoverSlide(pptx, opts)` — **A1 Cover** (Civic Navy left panel, Lambang Kota Batam, title, subtitle, metadata, editable URL placeholder)
    - `addDividerSlide(pptx, opts)` — **A1 Divider** (`slideNo`, `chapterNo`, `title`, `subtitle`, `topics[]`, `roles[]`)
    - `addClosingSlide(pptx, opts)` — **A1 Closing** (Lambang Kota Batam, closing summary, editable support contact placeholders, version)
    - `addSplitScreenSlide(pptx, opts)` — **A2 Split Annotated Screen** (`slideNo`, `crumb`, `title`, `subtitle`, `roles[]`, `shot`, `insetShot?`, `pins[]`, `steps[]`, `callout?`)
    - `addWideScreenSlide(pptx, opts)` — **A3 Wide Screen + Bottom Strip** (`slideNo`, `crumb`, `title`, `subtitle`, `roles[]`, `shot`, `insetShot?`, `pins[]`, `cards[]`, `callout?`)
    - `addFlowchartSlide(pptx, opts)` — **A4 Process Flowchart** (`slideNo`, `crumb`, `title`, `subtitle`, `roles[]`, `lanes[]`, `effectBox`, `callout?`)
    - `addReferenceTableSlide(pptx, opts)` — **A5 Reference & Matrix Table** (`slideNo`, `crumb`, `title`, `subtitle`, `roles[]`, `columns[]`, `rows[]`, `colWidths[]`, `footerNote?`, `customBlocks?`)
    - `addStoryboardSlide(pptx, opts)` — **A6 End-to-End Storyboard** (`slideNo`, `crumb`, `title`, `subtitle`, `roles[]`, `scenarioBadge`, `stages[4]`, `outcomeBanner`)
    - `resolveShot(manifest, key)` — returns `{ path, w, h, targets }` with aspect-ratio fitting helper (`fitImageBox(box, imgW, imgH)` so zero image ever stretches!) and pin projection (`projectPin(fittedBox, targetOrCoord)`).

- [ ] **Step 1: Create `scripts/manual-book/config/theme.mjs`**

Define exact hex values without `#` prefix (as required by `pptxgenjs`), font names (`Plus Jakarta Sans`, `Inter`, `Consolas`), 16:9 safe zones, and the 4 standardized `ROLE_BADGES`:

```js
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
export const REPO_ROOT = path.resolve(__dirname, '..', '..', '..');
export const SCREENSHOT_DIR = path.resolve(__dirname, '..', 'screenshots');
export const LOGO_PATH = path.join(REPO_ROOT, 'docs', 'Lambang_Kota_Batam.png');
export const OUTPUT_PPTX = path.join(REPO_ROOT, 'docs', 'Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx');

export const TOTAL_SLIDES = 61;
export const SLIDE_W = 13.333;
export const SLIDE_H = 7.5;
export const MARGIN_X = 0.6;
export const CONTENT_W = SLIDE_W - MARGIN_X * 2; // 12.133

export const COLORS = {
  civicNavy: '0F173E',
  sapphire: '1E40AF',
  sapphireHover: '1D4ED8',
  sapphireLight: 'DBEAFE',
  softTint: 'EFF6FF',
  canvasWhite: 'FFFFFF',
  surfaceSlate: 'F8FAFC',
  borderLight: 'E2E8F0',
  borderInput: 'CBD5E1',
  textPrimary: '0F172A',
  textSecondary: '475569',
  textMuted: '64748B',
  successFg: '047857',
  successBg: 'ECFDF5',
  successBorder: 'A7F3D0',
  warningFg: 'B45309',
  warningBg: 'FFFBEB',
  warningBorder: 'FDE68A',
  dangerFg: 'B91C1C',
  dangerBg: 'FEF2F2',
  dangerBorder: 'FECACA',
  neutralFg: '4B5563',
  neutralBg: 'F3F4F6',
  neutralBorder: 'D1D5DB',
};

export const FONTS = {
  heading: 'Plus Jakarta Sans',
  body: 'Inter',
  mono: 'Consolas',
};

export const ROLE_BADGES = {
  'Semua Peran': { fg: '475569', bg: 'F1F5F9', border: 'CBD5E1' },
  'Admin Unit': { fg: '1E40AF', bg: 'EFF6FF', border: 'BFDBFE' },
  'Pimpinan / Approver': { fg: '047857', bg: 'ECFDF5', border: 'A7F3D0' },
  'Super Admin': { fg: '0F173E', bg: 'E2E8F0', border: '94A3B8' },
};
```

- [ ] **Step 2: Create `scripts/manual-book/lib/layout.mjs`**

Implement all 6 archetype functions + shared primitives with careful overflow-safe geometry:
- `fitImageBox(frame, imgW, imgH)`: letterboxes image proportionally inside `frame` (`{ x, y, w, h }`) without ever distorting aspect ratio; returns exact `{ x, y, w, h }`.
- `addAnnotationPins(slide, fittedImg, shotMeta, pins)`: for each pin `{ n, target?, rx?, ry?, highlight? }`, computes exact `(x, y)` using `shotMeta.targets[pin.target]` (or manual relative `(rx, ry)` fallback `0..1`). If `highlight: true` and target has `nw/nh`, draws a native unfilled rounded rectangle (`line: { color: COLORS.sapphire, width: 1.5, dashType: 'dash' }`) around the target first, then draws a crisp `0.28 × 0.28 in` native Sapphire circle (`#1E40AF`, white `1.25 pt` outer border) with centered white bold number `n`.
- `addHeaderFooter(slide, { slideNo, crumb, title, subtitle, roles })`: renders breadcrumb, 20pt bold title, optional 1-line subtitle, right-aligned role badge pills (`rectRadius: 0.06`), thin divider lines, and bottom footer `SIBIMA — Buku Panduan Pengguna  |  Kecamatan Sagulung, Pemerintah Kota Batam` + `Hal. ${String(slideNo).padStart(2, '0')} / ${TOTAL_SLIDES}`.
- `addCalloutBox(slide, { x, y, w, h, variant, title, text })`: `variant` in `'tips' | 'penting' | 'peringatan'` with left 3.5pt solid accent bar + tinted background + bold label + body text (`9.5 pt`, lineSpacingMultiple `1.25`).
- `addRichStepText(step)`: parses inline `` `code` `` (rendered in `Consolas` Sapphire/Navy) and `**bold**` (rendered in SemiBold `#0F172A`) into `pptxgenjs` rich text run arrays!
- Support internal PPTX hyperlinks in `addReferenceTableSlide` rows via cell `{ text, hyperlinkSlide }` → `options.hyperlink = { slide: hyperlinkSlide }`.
- Support multi-lane flowcharts in `addFlowchartSlide`: 1 to 3 horizontal workflow lanes cleanly stacked inside `y=1.22..5.35`, with native rounded boxes (colored top border per role), right arrows between steps, semantic status badges (`Draft`, `Menunggu`, `Disetujui`, `Ditolak`), and bottom automatic-effect strip (`y=5.55..6.85`).

- [ ] **Step 3: Run a quick layout smoke check**

Write a one-liner verification command:
```powershell
node -e "import('./scripts/manual-book/lib/layout.mjs').then(m => { const keys = Object.keys(m); console.log('Exports:', keys.join(', ')); if (!keys.includes('addSplitScreenSlide') || !keys.includes('addFlowchartSlide')) process.exit(1); })"
```
Expected: Prints all exported functions cleanly with exit code 0.

- [ ] **Step 4: Commit Task 3**

```powershell
git add scripts/manual-book/config/theme.mjs scripts/manual-book/lib/layout.mjs
git commit -m "feat(manual-book): add Civic Editorial theme tokens and 6-archetype PPTX layout engine"
```

---

### Task 4: Content Modules — Bagian Awal & Bab 1 (Slides 1–10)

**Files:**
- Create: `scripts/manual-book/content/part0-intro.mjs`
- Create: `scripts/manual-book/content/part1-core.mjs`

**Interfaces:**
- Consumes: `lib/layout.mjs`, `config/theme.mjs`, `manifest` (shots: `login`, `layout-shell`, `dashboard-camat`, `profile`, `notifikasi`).
- Produces:
  - `buildPart0(pptx, manifest)` — generates **Slides 1–5**:
    - Slide 1: Cover Resmi (Lambang Kota Batam, `SIBIMA`, `Buku Panduan Pengguna`, `Sistem Informasi Barang Milik Daerah`, `Kecamatan Sagulung — Pemerintah Kota Batam`, `Versi 1.0`, editable `[https://sibima.sagulung.batam.go.id]`).
    - Slide 2: Lembar Pengesahan & Kontrol Dokumen (tabel kontrol versi `v1.0` + 2 blok tanda tangan editable `[Nama Kasubag Umum & Kepegawaian]` & `[Nama Camat Sagulung]` beserta `[NIP 19xxxxxxxxxxxxxxxx]` & `[Tanggal Pengesahan]`, plus catatan tipografi font `Plus Jakarta Sans` & `Inter`).
    - Slide 3: Daftar Isi 2-kolom dengan **hyperlink internal PowerPoint** tepat ke nomor slide divider tiap bab (`Bab 01 → 6`, `Bab 02 → 11`, `Bab 03 → 19`, `Bab 04 → 23`, `Bab 05 → 27`, `Bab 06 → 33`, `Bab 07 → 39`, `Bab 08 → 43`, `Bab 09 → 47`, `Bab 10 → 53`, `Bab 11 → 56`).
    - Slide 4: Tentang SIBIMA & Wilayah Kerja (kartu manfaat operasional + diagram/tabel 1 Kecamatan Sagulung membawahi 6 Kelurahan binaan).
    - Slide 5: Peta Baca Cepat per Peran & Matriks Hak Akses (6 role bawaan, cakupan unit `Semua / Binaan / Unit Sendiri`, kewenangan inti, dan tautan bab prioritas klik-able).
  - `buildPart1(pptx, manifest)` — generates **Slides 6–10**:
    - Slide 6: Divider Bab 01 (`Memulai & Pengenalan Antarmuka`).
    - Slide 7: Masuk Aplikasi (Login Email/NIP) & Lupa Kata Sandi (`login` shot + 4 pin anotasi + callout rate-limit & pemulihan sandi).
    - Slide 8: Anatomi Layar Utama & Navigasi Sidebar (`layout-shell` shot + 4 kartu bawah: 5 Grup Sidebar, Badge Persetujuan, Notifikasi & Profil, Tampilan Mobile).
    - Slide 9: Dashboard Eksekutif & Ringkasan Aset (`dashboard-camat` shot + 4 kartu bawah: Banner Pending, 4 KPI, Grafik Distribusi & Tren, Ringkasan Transaksi).
    - Slide 10: Profil Akun, Sesi Aktif & Pusat Notifikasi (`profile` shot + inset `notifikasi` + 4 langkah instruksi + callout keamanan sesi).

- [ ] **Step 1: Create `scripts/manual-book/content/part0-intro.mjs`**

Author Slides 1–5 using `addCoverSlide`, `addReferenceTableSlide` (with custom editable signature boxes on Slide 2 and 2-column hyperlinked TOC on Slide 3), and structured institutional metadata matching the spec verbatim.

- [ ] **Step 2: Create `scripts/manual-book/content/part1-core.mjs`**

Author Slides 6–10 using `addDividerSlide`, `addSplitScreenSlide`, and `addWideScreenSlide`, mapping every step `1..4` directly to the corresponding numbered native pin `①..④` on the captured screenshots.

- [ ] **Step 3: Syntax & module import check**

Run:
```powershell
node -e "Promise.all([import('./scripts/manual-book/content/part0-intro.mjs'), import('./scripts/manual-book/content/part1-core.mjs')]).then(() => console.log('part0 & part1 OK'))"
```
Expected: `part0 & part1 OK`.

- [ ] **Step 4: Commit Task 4**

```powershell
git add scripts/manual-book/content/part0-intro.mjs scripts/manual-book/content/part1-core.mjs
git commit -m "feat(manual-book): add content modules for intro and chapter 1 (slides 1-10)"
```

---

### Task 5: Content Modules — Bab 2 & Bab 3 Data Master (Slides 11–22)

**Files:**
- Create: `scripts/manual-book/content/part2-master.mjs`

**Interfaces:**
- Consumes: `lib/layout.mjs`, `manifest` (shots: `assets-index`, `assets-create`, `assets-show`, `assets-edit`, `assets-label`, `scan-desktop`, `scan-mobile`, `import-aset`, `categories-index`, `pegawai-index`, `pegawai-show`).
- Produces:
  - `buildPart2(pptx, manifest)` — generates **Slides 11–22**:
    - Slide 11: Divider Bab 02 (`Katalog Aset BMD & Label QR`).
    - Slide 12: Daftar Aset BMD — Pencarian, Filter & Pengurutan (`assets-index`, A3).
    - Slide 13: Menambah Aset Baru (`assets-create`, A2 — Subkategori level 2, Kode Barang `1.3.2.xx`, Nilai Perolehan/Buku, Multi-Foto maks 10/5MB).
    - Slide 14: Halaman Detail Aset & Timeline Riwayat (`assets-show`, A2).
    - Slide 15: Mengubah Data Aset & Aturan Field Terkunci (`assets-edit`, A2 — callout peringatan `unit`, `kondisi`, `status`, `pemegang` terkunci otomatis).
    - Slide 16: Mencetak Stiker Label QR Satuan & Massal (`assets-label`, A2).
    - Slide 17: Scan QR Code via Kamera Browser (`scan-desktop` + right-aligned mobile phone frame inset `scan-mobile`, A2).
    - Slide 18: Impor & Ekspor Massal Excel (`import-aset`, A2 — 4 tahap: Template → Unggah → `Memeriksa`/`Siap dikonfirmasi` & unduh error → Konfirmasi; berlaku untuk Aset, Kategori & Pegawai).
    - Slide 19: Divider Bab 03 (`Kategori Aset & Data Pegawai`, badges `Admin Unit`, `Pimpinan / Approver`).
    - Slide 20: Manajemen Kategori Aset 2-Level (`categories-index`, A2, badges `Admin Unit`, `Pimpinan / Approver`).
    - Slide 21: Manajemen Data Pegawai & Inventaris Dipegang (`pegawai-index` + inset `pegawai-show`, A2, badge `Admin Unit`).
    - Slide 22: Membuat Akun Login dari Data Pegawai (`pegawai-show`, A2, badges `Pimpinan / Approver`, `Super Admin` — aturan 1 role per akun & batas delegasi).

- [ ] **Step 1: Create `scripts/manual-book/content/part2-master.mjs`**

Write complete, concise, semi-formal instructive Indonesian copy for all 12 slides (Slides 11–22) with exact SIBIMA button names, field constraints, pin targets, and tips/penting callouts.

- [ ] **Step 2: Syntax & module import check**

Run:
```powershell
node -e "import('./scripts/manual-book/content/part2-master.mjs').then(() => console.log('part2 OK'))"
```
Expected: `part2 OK`.

- [ ] **Step 3: Commit Task 5**

```powershell
git add scripts/manual-book/content/part2-master.mjs
git commit -m "feat(manual-book): add content module for chapters 2-3 master data (slides 11-22)"
```

---

### Task 6: Content Modules — Bab 4, 5, 6, 7 Transaksi & Persetujuan (Slides 23–42)

**Files:**
- Create: `scripts/manual-book/content/part3-transactions.mjs`

**Interfaces:**
- Consumes: `lib/layout.mjs`, `manifest` (shots: `penerimaan-create`, `penerimaan-show`, `mutasi-create`, `mutasi-modal`, `mutasi-show`, `requests-create`, `requests-show`, `requests-index`, `reports-create`, `reports-index`, `persetujuan-index`, `persetujuan-action`, `persetujuan-cancel-reassign`).
- Produces:
  - `buildPart3(pptx, manifest)` — generates **Slides 23–42** (20 slides):
    - **Bab 4 — Penerimaan Aset Baru (23–26):**
      - 23: Divider Bab 04.
      - 24: Flowchart `penerimaan_aset` (A4: Draft Admin Kec. → Verifikasi Kasubag → Persetujuan Camat → Aset Terbentuk Otomatis).
      - 25: Membuat & Edit Draft Berita Acara Penerimaan (`penerimaan-create`, A2).
      - 26: Memantau Detail Penerimaan & Efek Persetujuan (`penerimaan-show`, A2).
    - **Bab 5 — Mutasi & Pengembalian Aset (27–32):**
      - 27: Divider Bab 05.
      - 28: Panduan Memilih 6 Jenis Mutasi & Pengembalian (A5 decision table matching `WorkflowDefaults.php` 100%).
      - 29: Flowchart 3 Alur Mutasi Lintas Unit (A4, 3 lanes: `mutasi_kec_ke_kel` 4 tahap, `mutasi_antar_kel` 3 tahap, `retur_kel_ke_kec` 4 tahap).
      - 30: Flowchart Mutasi Internal & Pengembalian Aset (A4, 3 lanes: `mutasi_internal_kec`, `mutasi_internal_kel`, `pengembalian_aset`).
      - 31: Cara Mengajukan Mutasi / Pengembalian Aset (`mutasi-create` + inset `mutasi-modal`, A2).
      - 32: Memantau Detail Mutasi & Penguncian Aset (`mutasi-show`, A2 — status `dalam_proses` terkunci sampai selesai/ditolak/dibatalkan).
    - **Bab 6 — Permohonan Aset & Lapor Rusak/Hilang (33–38):**
      - 33: Divider Bab 06.
      - 34: Permohonan Aset: Pegawai vs Unit & Flowchart Persetujuan (A4, 2 lanes: `permohonan_pegawai` → Atasan Unit, `permohonan_unit` → Kasubag, lanjut Pemenuhan/Penutupan).
      - 35: Membuat, Memenuhi (`Fulfill`) & Menutup Permohonan (`requests-create` + inset `requests-show`, A2).
      - 36: Lapor Rusak / Hilang: Jenis Kondisi & Flowchart Persetujuan (A4: `lapor_rusak_hilang` → Atasan Unit → update kondisi & history otomatis).
      - 37: Cara Membuat Laporan Aset Rusak / Hilang (`reports-create`, A2).
      - 38: Memantau Riwayat Permohonan & Laporan Insiden (`requests-index` + side-by-side/inset `reports-index`, A3).
    - **Bab 7 — Kotak Persetujuan (39–42):**
      - 39: Divider Bab 07 (`Pimpinan / Approver`).
      - 40: Mengenal Kotak Persetujuan & Indikator Antrean (`persetujuan-index`, A3).
      - 41: Menyetujui (`Approve`) & Menolak (`Reject`) Pengajuan (`persetujuan-action`, A2 — callout aturan pengaju tidak dapat menyetujui pengajuannya sendiri).
      - 42: Membatalkan Pengajuan & Mengalihkan Approver (`Reassign`) (`persetujuan-cancel-reassign`, A2).

- [ ] **Step 1: Create `scripts/manual-book/content/part3-transactions.mjs`**

Author all 20 slides (Slides 23–42) verifying every single workflow step against `app/Support/WorkflowDefaults.php` and `docs/DETAIL_RBAC_SISTEM.md`.

- [ ] **Step 2: Syntax & module import check**

Run:
```powershell
node -e "import('./scripts/manual-book/content/part3-transactions.mjs').then(() => console.log('part3 OK'))"
```
Expected: `part3 OK`.

- [ ] **Step 3: Commit Task 6**

```powershell
git add scripts/manual-book/content/part3-transactions.mjs
git commit -m "feat(manual-book): add content module for chapters 4-7 transactions and approvals (slides 23-42)"
```

---

### Task 7: Content Modules — Bab 8, 9, 10, 11 Laporan, Admin, Skenario & FAQ (Slides 43–61)

**Files:**
- Create: `scripts/manual-book/content/part4-reports-admin.mjs`
- Create: `scripts/manual-book/content/part5-scenarios-faq.mjs`

**Interfaces:**
- Consumes: `lib/layout.mjs`, `manifest` (shots: `laporan-aset`, `laporan-mutasi`, `laporan-rusak-hilang`, `users-index`, `users-edit`, `roles-edit`, `workflow-edit`, `activity-logs`, `activity-logs-diff`).
- Produces:
  - `buildPart4(pptx, manifest)` — generates **Slides 43–52**:
    - 43: Divider Bab 08 (`Laporan & Rekapitulasi Excel`).
    - 44: Laporan Aset & Unduh Excel (`laporan-aset`, A3).
    - 45: Laporan Mutasi & Unduh Excel (`laporan-mutasi`, A3).
    - 46: Laporan Rusak & Hilang & Unduh Excel (`laporan-rusak-hilang`, A3).
    - 47: Divider Bab 09 (`Administrasi & Pengaturan Sistem`, `Super Admin`).
    - 48: Prinsip RBAC Dinamis & Perlindungan Akses (A4 diagram: `Otorisasi = Permission AND Cakupan Unit (all/binaan/own)` + Batas Delegasi + `AccessGuard`).
    - 49: Pengaturan Pengguna (`users-edit` + inset `users-index`, A2).
    - 50: Pengaturan Role & Matriks Hak Akses (`roles-edit`, A3).
    - 51: Pengaturan Alur Persetujuan 10 Workflow (`workflow-edit`, A2 — snapshot pada saat pengajuan + Reset ke Default).
    - 52: Log Aktivitas & Diff Inspector (`activity-logs` + inset `activity-logs-diff`, A3 — retensi 90 hari, khusus Super Admin).
  - `buildPart5(pptx, manifest)` — generates **Slides 53–61**:
    - 53: Divider Bab 10 (`Contoh Skenario End-to-End`).
    - 54: Skenario 1: Siklus Aset Baru Masuk hingga Label QR (A6 4-stage storyboard).
    - 55: Skenario 2: Distribusi Kelurahan hingga Pelaporan Insiden (A6 4-stage storyboard).
    - 56: Divider Bab 11 (`FAQ, Troubleshooting & Glosarium`).
    - 57: FAQ & Solusi: Login, Akun & Hak Akses (A5 table: 5 masalah nyata → penyebab → solusi).
    - 58: FAQ & Solusi: Transaksi, Impor Excel & Scan QR (A5 table: 5 masalah nyata → penyebab → solusi).
    - 59: Glosarium Istilah BMD & Organisasi (A5 table: 8 istilah).
    - 60: Glosarium Istilah Transaksi, Alur & Sistem (A5 table: 9 istilah).
    - 61: Penutup & Informasi Dukungan Teknis (A1 Closing: Lambang Kota Batam, editable kontak admin Kecamatan Sagulung, versi `v1.0`).

- [ ] **Step 1: Create `scripts/manual-book/content/part4-reports-admin.mjs`**

Author Slides 43–52 using `addDividerSlide`, `addWideScreenSlide`, `addSplitScreenSlide`, and `addFlowchartSlide`.

- [ ] **Step 2: Create `scripts/manual-book/content/part5-scenarios-faq.mjs`**

Author Slides 53–61 using `addDividerSlide`, `addStoryboardSlide`, `addReferenceTableSlide`, and `addClosingSlide`.

- [ ] **Step 3: Syntax & module import check**

Run:
```powershell
node -e "Promise.all([import('./scripts/manual-book/content/part4-reports-admin.mjs'), import('./scripts/manual-book/content/part5-scenarios-faq.mjs')]).then(() => console.log('part4 & part5 OK'))"
```
Expected: `part4 & part5 OK`.

- [ ] **Step 4: Commit Task 7**

```powershell
git add scripts/manual-book/content/part4-reports-admin.mjs scripts/manual-book/content/part5-scenarios-faq.mjs
git commit -m "feat(manual-book): add content modules for chapters 8-11 reports, admin, scenarios and FAQ (slides 43-61)"
```

---

### Task 8: PPTX Orchestrator (`build-pptx.mjs`), OOXML Validator, PowerPoint Visual QA & Cleanup

**Files:**
- Create: `scripts/manual-book/build-pptx.mjs`
- Create: `scripts/manual-book/validate-pptx.mjs`
- Create: `scripts/manual-book/qa-export.ps1`
- Create (Generated Deliverable): `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx`

**Interfaces:**
- Consumes: `config/theme.mjs`, `lib/layout.mjs`, `content/part0..part5`, `scripts/manual-book/screenshots/manifest.json`.
- Produces:
  - `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx` (61 slides, verified structurally & visually).
  - Structural QA pass report (`validate-pptx.mjs` exit 0).
  - Visual QA inspection via PowerPoint COM (`qa-export.ps1` → temporary PNGs in `scripts/manual-book/qa-slides/`, inspected, refined if any clipping/misalignment found, then `qa-slides/` removed).

- [ ] **Step 1: Create `scripts/manual-book/build-pptx.mjs`**

```js
import fs from 'node:fs';
import path from 'node:path';
import { OUTPUT_PPTX, SCREENSHOT_DIR, TOTAL_SLIDES } from './config/theme.mjs';
import { createDeck, getSlideCount } from './lib/layout.mjs';
import { buildPart0 } from './content/part0-intro.mjs';
import { buildPart1 } from './content/part1-core.mjs';
import { buildPart2 } from './content/part2-master.mjs';
import { buildPart3 } from './content/part3-transactions.mjs';
import { buildPart4 } from './content/part4-reports-admin.mjs';
import { buildPart5 } from './content/part5-scenarios-faq.mjs';

const manifestPath = path.join(SCREENSHOT_DIR, 'manifest.json');
if (!fs.existsSync(manifestPath)) {
  throw new Error(`Missing screenshot manifest at ${manifestPath}. Run "npm run capture" first.`);
}

const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
const pptx = createDeck();

buildPart0(pptx, manifest);
buildPart1(pptx, manifest);
buildPart2(pptx, manifest);
buildPart3(pptx, manifest);
buildPart4(pptx, manifest);
buildPart5(pptx, manifest);

const actualCount = getSlideCount(pptx);
if (actualCount !== TOTAL_SLIDES) {
  throw new Error(`Expected exactly ${TOTAL_SLIDES} slides, but generated ${actualCount}.`);
}

await pptx.writeFile({ fileName: OUTPUT_PPTX });
console.log(`Generated ${OUTPUT_PPTX} (${actualCount} slides).`);
```

- [ ] **Step 2: Create `scripts/manual-book/validate-pptx.mjs`**

Inspect `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx` using `jszip`:
1. Assert exactly `61` entries matching `^ppt/slides/slide\d+\.xml$`.
2. Assert embedded media files in `ppt/media/` include Lambang Kota Batam + all screenshots (non-zero size, >= 35 PNG files).
3. Assert internal slide hyperlinks in `ppt/slides/_rels/slide3.xml.rels` (Daftar Isi) and `slide5.xml.rels` (Peta Baca Cepat) resolve to existing `slideN.xml` targets.
4. Scan all slide XML text for accidental broken strings (`TBD`, `TODO`, `undefined`, `NaN`, `[object Object]`) — fail if any found.
5. Verify expected editable placeholders (`[Nama Camat Sagulung]`, `[https://sibima.sagulung.batam.go.id]`) exist on Slides 1 & 2, and footer `Hal. 02 / 61`..`Hal. 60 / 61` exist on content slides.

- [ ] **Step 3: Create `scripts/manual-book/qa-export.ps1`**

```powershell
param(
    [string]$PptxPath = (Resolve-Path "$PSScriptRoot\..\..\docs\Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx").Path,
    [string]$OutDir = "$PSScriptRoot\qa-slides"
)

$ErrorActionPreference = 'Stop'
if (Test-Path $OutDir) { Remove-Item $OutDir -Recurse -Force }
New-Item -ItemType Directory -Path $OutDir | Out-Null

$ppt = New-Object -ComObject PowerPoint.Application
try {
    $pres = $ppt.Presentations.Open($PptxPath, $true, $false, $false)
    try {
        $pres.SaveCopyAs($OutDir, 18) # ppSaveAsPNG = 18
        Write-Host "Exported $($pres.Slides.Count) slides to $OutDir"
    } finally {
        $pres.Close()
    }
} finally {
    $ppt.Quit()
    [System.Runtime.Interopservices.Marshal]::ReleaseComObject($ppt) | Out-Null
}
```

- [ ] **Step 4: Build PPTX, run structural validation, and export QA PNGs**

Run:
```powershell
npm --prefix scripts/manual-book run build
npm --prefix scripts/manual-book run validate
powershell -ExecutionPolicy Bypass -File scripts/manual-book/qa-export.ps1
```
Expected:
- `Generated ...\docs\Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx (61 slides).`
- `validate-pptx.mjs` exits 0 with all assertions green.
- `scripts/manual-book/qa-slides/Slide1.PNG` .. `Slide61.PNG` exported cleanly.

- [ ] **Step 5: Visual QA inspection & layout fix-pass**

Visually inspect representative slides across **every archetype and chapter** using `read_file` on `scripts/manual-book/qa-slides/Slide*.PNG` (minimum: Slides 1, 2, 3, 5, 6, 7, 8, 9, 12, 13, 16, 17, 18, 24, 28, 29, 31, 34, 40, 41, 44, 48, 50, 51, 52, 54, 57, 59, 61 — plus any slide with dense tables/flowcharts):
- Check for zero text clipping, zero overlapping badges/headers, exact alignment of native callout pins (`① ② ③`) onto real UI buttons/fields, clean whitespace, and legible table rows.
- If ANY visual flaw is found: fix the coordinates/font-size/copy in `lib/layout.mjs` or `content/*.mjs`, re-run `build` + `validate` + `qa-export.ps1`, and re-inspect the fixed slides until spotless!

- [ ] **Step 6: Clean temporary QA & demo artifacts and verify repo hygiene**

Run:
```powershell
Remove-Item -Recurse -Force scripts/manual-book/qa-slides -ErrorAction SilentlyContinue
Remove-Item -Force storage/app/manual-book-demo.sqlite -ErrorAction SilentlyContinue
Remove-Item -Recurse -Force storage/app/public/manual-book-demo -ErrorAction SilentlyContinue
php artisan test --compact tests/Feature/ManualBookDemoSeederTest.php
git status --short
```
Expected:
- Temporary SQLite, QA PNGs, and demo GD photos removed.
- `package.json` and `composer.json` root untouched.
- `ManualBookDemoSeederTest` still passes cleanly (`Storage::fake`).

- [ ] **Step 7: Commit Task 8 & final deliverable**

```powershell
git add scripts/manual-book/build-pptx.mjs scripts/manual-book/validate-pptx.mjs scripts/manual-book/qa-export.ps1 docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx
git commit -m "feat(manual-book): generate and verify 61-slide SIBIMA PPTX manual book v1.0"
```
