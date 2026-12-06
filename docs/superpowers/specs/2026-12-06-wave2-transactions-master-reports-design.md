# Desain Perbaikan Wave 2 — Integritas Transaksional, Master Data, Laporan & Bulk Import/Export

Tanggal: 2026-12-06
Branch kerja: `fix/wave2-transactions-master-reports` (bercabang dari `staging` @ `9a484ec`)
DDR terkait: `docs/superpowers/decisions/2026-12-06-wave2-transactions-master-reports-ddr.md`

---

## 1. Tujuan & Ruang Lingkup

Wave 2 menutup seluruh celah integritas transaksional, integritas master data, akurasi laporan & dashboard, keandalan bulk import/export, keamanan cetak label QR, serta kompatibilitas PHP 8.5 & perintah CLI media yang ditemukan pada audit `staging`.

### Cakupan ID Temuan

| Area | ID | Ringkasan Perbaikan |
|---|---|---|
| Label QR & Print | `C1`, `M10` | `<meta name="csrf-token">` di `app.blade.php`, penanganan error `PrintLabelModal.tsx` tanpa fallback GET buta pada 403/422, cek ulang `aset.print-label` + aset kosong di `AssetLabelController::printTicket()`, gating `can.printLabel` di `AssetController::show()` & `Assets/Show.tsx`. |
| Penomoran & Locking | `H13` | Tabel `document_sequences` + `App\Support\DocumentSequence` (DDR-08) untuk `LP/YYYY/NNNN`, `PM/YYYY/NNNN`, `MUT/{nomor}/{seq}`, `nomor_register`, dan suffix `kode_barang` (bebas overflow leksikografis `> 9999` & gap-lock/empty-range race); perbaiki `maxKodeBarangSuffix()` agar hanya membaca leaf numerik langsung. |
| Lintas Workflow & Tanggal | `C7`, `M3` | Blokir lapor rusak/hilang untuk aset berstatus `DalamProses` di `AssetReportController::create()`, `AssetReportService::create()`, dan `AssetReportEffect::apply()` (DDR-07); filter `where('status', DalamProses)` di `AssetMutation::release()`; batas tanggal `after_or_equal:1900-01-01` & `before_or_equal:today` pada BA, Mutasi, dan Laporan Insiden; rollback cleanup + thumbnail pada foto `AssetReportService`. |
| Penerimaan Aset | `H7`, `H8` | Eager-load `photos` di `PenerimaanAsetController::show()` dan tampilkan lampiran dokumen, `catatan`, kategori, dan kondisi item di `Penerimaan/Show.tsx`; batasi `no_berita_acara` (`max:90`), `items` (`max:100`), `jumlah_unit` (`max:500`, total `<= 1000`), `nilai_per_unit` (`max:9999999999999`), `dokumen` (`max:10`), larang `kondisi_awal = hilang`; lock draft (`lockForUpdate()`) pada `update()`/`destroy()`; hapus file setelah commit & bersihkan upload gagal saat rollback (juga di `AssetService`); cegah bentrok UNIQUE `no_dokumen` di `PenerimaanAsetEffect` (DDR-09). |
| Mutasi & Permohonan | `H6`, `H9`, `M4`, `M10` | Eager-load `items.asset` di `AssetMutationRepository::paginateForUser()`; hapus dead code `AssetMutation::photos()` & `findById()` + perbaiki bug tampilan `oldHolder` di `AssetMutations/Show.tsx` (DDR-13); tolak mutasi `Internal` no-op ke pemegang sama; validasi ulang eksistensi & unit `target_holder_id` di `AssetMutationEffect::apply()` + fallback `$previousHolder`; wajibkan `current_holder_id === null` untuk pemenuhan permohonan `Pegawai` maupun `Unit` di `AssetRequestService` + guard `$approval !== null` pada `close()` & dukung `all`-scope di `inFulfillScope()`. |
| Master Kategori Aset | `H10` | `EloquentAssetCategoryRepository::hasDependents()` ikut mengecek `BeritaAcaraItem` & `AssetRequest`; blokir promosi subkategori yang masih direferensikan (`assets`, `berita_acara_items`, `asset_requests`) ke kategori utama (`parent_id = null`) di `AssetCategoryRequest` & `AssetCategory::booted()`; validasi format & keunikan `code`; `AssetCategories/Edit.tsx` inisialisasi `code` dari `category.code ?? ''`. |
| Laporan, Dashboard & Excel | `H12`, `M7`, `M8`, `M10` | Deduplikasi nilai per `asset_id` + output kategori induk pada `AssetReportExcel` (DDR-10); ubah header kolom B `AssetRecapWorkbook` menjadi `'Kode Kategori'` + hitung total dari baris hasil query tanpa redundant `$recap->for()` (DDR-10); tambah cek `canAccessUnit` & batasi `kondisi` (`rusak_ringan`, `rusak_berat`, `hilang`) di `LaporanRusakHilangRequest` + kirim `langkah` di `LaporanRusakHilangController`; permission-gating & unit filter di `DashboardService::antrean()`; split policy netralisasi formula injection di `ReportSheetWriter` & `TabularExcel` (DDR-11). |
| Bulk Import | `H11`, `M10` | Nonaktifkan evaluasi formula (`$calculateFormulas = false`) & batasi kolom baca di `ExcelRows`; tulis ulang `path_hasil` atomik saat `commit()` agar error/duplikat commit tampil di `preview()`/`errorReport()`; klaim atomik `SIAP -> KEDALUWARSA` sebelum hapus file di `prune()` + bersihkan file mentah setelah `validate()` & `path_hasil` lama pada `SELESAI`/`GAGAL`; verifikasi ulang `is_active` & izin uploader; cek `Unit` scope sebelum duplikat + bungkus `excelToDateTimeObject()` dalam `try/catch` + tolak tahun mentah / serial tak valid + cap `nomor_register <= 4294967295` + sinkronisasi auto-register intra-file di `AsetImporter`; konsistensi parent-child intra-file di `KategoriImporter`; validasi format `email_dinas` di `PegawaiImporter`; `ImportController` buka `?batch={id}` di luar 20 terbaru; `Import/Index.tsx` pakai penyebut `jumlah_baru` saat `memproses` (DDR-12). |
| PHP 8.5 & CLI Media | `M1`, `M2` | Hapus `imagedestroy()` terdepresiasi di `ThumbnailService` (+ guard GD & helper `exists()`); hormati `--force` & filter non-gambar di `GenerateThumbnails`; validasi byte gambar asli (`getimagesizefromstring`) & format `drive_id` sebelum overwrite/simpan di `SyncAssetPhotos` (DDR-13). |

### Di Luar Ruang Lingkup
- `D4–D6` (migrasi streaming Excel writer di atas 10.000 baris) dan `D7` (dukungan URL QR numerik lama) — disepakati di luar scope.
- `M9`, `M11`, `M12`, `L1`, sisa gating/validasi UI `H14`, dan ESLint polish — masuk **Wave 3**.

---

## 2. Arsitektur Perubahan per Komponen

### 2.1 Label QR & Print Security (`C1`, `M10`)
- Tambahkan `<meta name="csrf-token" content="{{ csrf_token() }}">` di `<head>` `resources/views/app.blade.php`.
- Di `PrintLabelModal.tsx`, baca status HTTP dari `fetch(route('assets.labels.prepare'))`:
  - Bila status `403` atau `422` (atau 4xx non-419), tutup tab kosong `win`, tampilkan pesan error inline dari JSON `message` (jangan fallback ke GET).
  - Hanya gunakan fallback GET bila terjadi kegagalan jaringan murni (`TypeError`).
- Di `AssetLabelController::printTicket()`:
  - Cek `abort_unless($request->user()->can('aset.print-label'), 403);` sebelum memproses tiket.
  - Bila `$assets->isEmpty()`, balas `404`.
- Di `AssetController::show()`, kirim `'printLabel' => $request->user()->can('aset.print-label')` di prop `can`, dan bungkus tombol *"Cetak Label QR"* di `resources/js/Pages/Assets/Show.tsx` dengan `{can.printLabel && (...)}`.

### 2.2 Penomoran Transaksi & Register Atomik (`H13`, DDR-08)
- Migrasi `create_document_sequences_table`:
  - `key` (`string(120)`, primary key)
  - `last_number` (`unsignedBigInteger`, default `0`)
  - `timestamps`
- Helper `App\Support\DocumentSequence::next(string $key, int $existingMax = 0): int`:
  - Berjalan di dalam transaksi (baik transaksi pemanggil maupun transaksi baru).
  - Memastikan baris `key` ada (`insertOrIgnore`), lalu mengunci baris dengan `lockForUpdate()`.
  - Menghitung `$next = max((int) $row->last_number, $existingMax) + 1`, memperbarui `last_number = $next`, dan mengembalikan `$next`.
- Penerapan:
  - `AssetReportService::nextNumber()`: key `"asset_report:{$year}"`, `$existingMax` diambil dari query panjang+leksikografis (`ORDER BY LENGTH(nomor_laporan) DESC, nomor_laporan DESC`) agar angka `>= 10000` terurut numerik; format `sprintf('LP/%d/%04d', $year, $seq)`.
  - `AssetRequestService::nextNumber()`: key `"asset_request:{$year}"`, `$existingMax` dengan `ORDER BY LENGTH(nomor_permohonan) DESC, nomor_permohonan DESC`; format `sprintf('PM/%d/%04d', $year, $seq)`.
  - `AssetRequestService::fulfillUnit()`: key `"request_mutation:{$locked->nomor_permohonan}"`, `$existingMax` dari suffix numerik maksimum mutasi berawalan `"MUT/{$locked->nomor_permohonan}/"`.
  - `EloquentAssetRepository`:
    - `maxKodeBarangSuffix(string $prefix)`: escape wildcard LIKE (`\`, `%`, `_`) dan hanya parse segmen leaf langsung (`ctype_digit($rest)` tanpa titik tambahan).
    - `AssetService::create()`, `AssetService::update()`, dan `PenerimaanAsetEffect::apply()` menggunakan `DocumentSequence::next("asset_register:{$kodeBarang}", $existingMax)` dan `DocumentSequence::next("asset_kode_suffix:{$categoryCode}", $existingMax)` agar aman dari race empty-range.

### 2.3 Integritas Lintas Workflow & Batas Tanggal (`C7`, `M3`, DDR-07)
- `AssetReportController::create()`: tambahkan `->where('status', AssetStatus::Aktif)` pada daftar aset yang dapat dilaporkan.
- `AssetReportService::create()`: tolak jika `$asset->status !== AssetStatus::Aktif` dengan pesan jelas (*"Aset sedang dalam proses mutasi dan tidak dapat dilaporkan rusak/hilang sebelum proses mutasi selesai atau dibatalkan."*). Simpan foto di dalam blok `try/catch` (hapus file yang baru terunggah bila transaksi gagal) dan hasilkan thumbnail via `ThumbnailService::generate()`.
- `AssetReportEffect::apply()`: kunci `$approvable` (`lockForUpdate()`), cek `$approvable->status === AssetReportStatus::Pending`, kunci `$asset`, dan tolak jika `$asset->status !== AssetStatus::Aktif`.
- `AssetMutation::release()`: ubah update menjadi `Asset::whereIn('id', $assetIds)->where('status', AssetStatus::DalamProses)->update(['status' => AssetStatus::Aktif])`.
- Batas tanggal (`M3`):
  - `StoreAssetReportRequest`: `tanggal_kejadian` = `['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today']`.
  - `StoreAssetMutationRequest`: `tanggal_mutasi` = `['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today']`.
  - `StoreBeritaAcaraRequest`: `tanggal_penerimaan` = `['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today']`.

### 2.4 Penerimaan Aset (`H7`, `H8`, DDR-09)
- `StoreBeritaAcaraRequest`:
  - `no_berita_acara`: `max:90` (menyisakan ruang untuk suffix `-001` agar tidak melebihi batas `max:100` pada `assets.no_dokumen`).
  - `items`: `['required', 'array', 'min:1', 'max:100']`.
  - `items.*.jumlah_unit`: `['required', 'integer', 'min:1', 'max:500']` + validasi `after()` agar total seluruh `jumlah_unit` dalam 1 BA maksimal `1000`.
  - `items.*.nilai_per_unit`: `['required', 'numeric', 'min:0', 'max:9999999999999']`.
  - `items.*.kondisi_awal`: `['required', Rule::in([Kondisi::Baik->value, Kondisi::RusakRingan->value, Kondisi::RusakBerat->value])]`.
  - `dokumen`: `['nullable', 'array', 'max:10']`.
- `PenerimaanAsetController`:
  - `formOptions()`: saring `Kondisi::Hilang` dari `kondisiOptions`.
  - `show()`: tambahkan `'photos'` ke `$beritaAcara->load([...])`.
  - `update()` & `destroy()`: re-fetch `BeritaAcaraPenerimaan::whereKey($beritaAcara->id)->lockForUpdate()->firstOrFail()` di dalam `DB::transaction()` dan verifikasi `status === Draft` (bila bukan draft lagi, lempar/kembali dengan flash `error`). Pisahkan penghapusan file fisik hingga setelah transaksi berhasil (dan hapus thumbnail via `ThumbnailService::deleteThumbnails()`), serta hapus file yang baru diunggah bila transaksi rollback. Generate thumbnail untuk dokumen gambar (bukan PDF).
- `PenerimaanAsetEffect`:
  - Eager-load `items.category`; tolak bila `$item->kondisi_awal === Kondisi::Hilang` atau `$item->asset_ids !== null` (idempoten).
  - Sebelum menyimpan aset, bangun kandidat `no_dokumen = "{$approvable->no_berita_acara}-" . str_pad((string) $seq, 3, '0', STR_PAD_LEFT)` dan majukan `$seq` bila sudah terpakai di tabel `assets` (DDR-09).
- `AssetService`: lacak path foto yang baru disimpan di `create()`/`update()` dan hapus beserta thumbnail pada blok `catch` bila transaksi gagal.
- `resources/js/Pages/Penerimaan/Show.tsx`: tampilkan `catatan` (bila ada), kategori & badge kondisi pada tiap item rincian barang, serta kartu **Dokumen Pendukung** (`beritaAcara.photos`) dengan preview gambar dan tautan buka/unduh untuk PDF.

### 2.5 Mutasi Aset & Permohonan Aset (`H6`, `H9`, `M4`, `M10`, DDR-13)
- `AssetMutationRepository`: eager-load `'items.asset'` di `paginateForUser()`; hapus method mati `findById()`.
- Hapus dead code `AssetMutation::photos()` (`AssetMutation.php`, `AssetMutationController.php`, `AssetMutations/Show.tsx`, `resources/js/types/index.d.ts`) dan perbaiki `AssetMutations/Show.tsx` agar `oldHolder` tidak jatuh balik ke `asset.current_holder` setelah mutasi disetujui.
- `AssetMutationService`:
  - Tolak mutasi `Internal` jika `(int) $item['target_holder_id'] === $asset->current_holder_id`.
  - Di `assertHoldersBelongToUnit()`: pastikan jumlah pegawai ditemukan di `$destUnit->id` sama persis dengan jumlah unique `$holderIds` (menolak ID pegawai tidak ada maupun dari unit lain).
- `AssetMutationEffect::apply()`:
  - Kunci `$approvable` (`lockForUpdate()`) dan cek `status === MutationStatus::Pending`.
  - Eager-load `currentHolder` bersama `Asset::whereIn(...)->lockForUpdate()->with('currentHolder')->get()`.
  - Validasi ulang `target_holder_id`: untuk `Internal` wajib ada & masih berada di `destination_unit_id`; untuk `AntarUnit` jika `target_holder_id !== null` wajib masih ada & berada di `destination_unit_id`.
  - Pada riwayat `Pengembalian`, gunakan fallback `'pegawai (terhapus)'` bila `$previousHolder === null`.
- `AssetRequestService`:
  - `eligibleAssets()` & `assertAssetEligible()`: wajibkan `current_holder_id === null` untuk **semua** jenis permohonan (`Pegawai` maupun `Unit`).
  - `inFulfillScope()`: izinkan pengguna bercakupan global (`accessibleUnitIds() === null`) untuk jenis `Unit` maupun `Pegawai`.
  - `close()`: cek `$approval !== null` sebelum memanggil `$request->creator->notify(...)`.

### 2.6 Master Data Kategori Aset (`H10`)
- `AssetCategory`: tambahkan relasi `beritaAcaraItems()` dan `assetRequests()`. Di `booted()` `saving`, blokir perubahan `$category->exists && $category->getOriginal('parent_id') !== null && $category->parent_id === null` apabila kategori memiliki `assets`, `beritaAcaraItems`, atau `assetRequests`.
- `EloquentAssetCategoryRepository::hasDependents()`: cek `children()->exists() || assets()->exists() || beritaAcaraItems()->exists() || assetRequests()->exists()`.
- `AssetCategoryRequest`: validasi `code` dengan `['nullable', 'string', 'max:50', 'regex:/^\d+(\.\d+)*$/', Rule::unique('asset_categories', 'code')->ignore($category?->id)]`; di `after()`, tambahkan error validasi pada `parent_id` saat mencoba mempromosikan subkategori yang sudah dipakai menjadi kategori utama.
- `resources/js/Pages/AssetCategories/Edit.tsx`: inisialisasi `code` dengan `category.code ?? ''`.

### 2.7 Laporan, Dashboard & Excel Formula Safety (`H12`, `M7`, `M8`, `M10`, DDR-10, DDR-11)
- `ReportSheetWriter`: tambahkan sanitizer formula untuk semua sel teks (termasuk `kop()` dan baris data) — karakter awal `=`, `+`, `-`, `@`, `\t`, `\r` (termasuk bila didahului spasi/tab) diawali apostrof `'` + `DataType::TYPE_STRING` + `setQuotePrefix(true)`.
- `TabularExcel`: pertahankan nilai literal string (agar ekspor/impor round-trip seperti `+62...` tetap utuh) dengan `DataType::TYPE_STRING`, dan aktifkan `setQuotePrefix(true)` pada sel string yang diawali karakter formula.
- `AssetReportExcel`:
  - Lacak `$allSeen` & `$approvedSeen` (`asset_id => true`) agar `nilai_perolehan` & `nilai_buku` pada `"Total Semua Status"` dan `"Total Disetujui"` dideduplikasi per `asset_id` (identik dengan `AssetReportRecapService`).
  - Eager-load `asset.category.parent` dan tampilkan kategori induk (`$r->asset?->category?->parent?->name ?? $r->asset?->category?->name ?? '-'`) pada kolom `'Kategori'`.
- `AssetRecapWorkbook` & `LaporanAsetController::unduh()`:
  - Ubah header kolom B dari `'ID Aset'` menjadi `'Kode Kategori'` (DDR-10).
  - Hitung `$totalPerolehan` dan `$totalBuku` langsung saat mengiterasi `$assets` sehingga baris `TOTAL` selalu konsisten dengan daftar baris, dan hapus pemanggilan `$recap->for()` yang mubazir pada `unduh()`.
- `LaporanRusakHilangRequest` & `LaporanRusakHilangController`:
  - Tambahkan `after()` cek `canAccessUnit` (identik dengan `LaporanAsetRequest`).
  - Batasi `kondisi` hanya `[Kondisi::RusakRingan->value, Kondisi::RusakBerat->value, Kondisi::Hilang->value]`.
  - Sertakan `'langkah' => $a->step_order` pada array `riwayat_persetujuan` di `row()`.
- `DashboardService::antrean()`:
  - Terima `$ids` (mengikuti filter unit terpilih di dashboard).
  - Gate `persetujuan_menunggu` dengan `$user->can('persetujuan.view') && $user->can('persetujuan.act')`.
  - Gate `permohonan_menunggu_pemenuhan` dengan `$user->can('permohonan.fulfill')` dan persempit query `AssetRequest` dengan `whereIn('unit_id', ...)` (termasuk kelurahan binaan untuk kecamatan) sebelum filter `canFulfill()`.
  - Gate `laporan_pending` dengan `$user->can('laporan-insiden.view')` dan `mutasi_pending` dengan `$user->can('mutasi.view')`.

### 2.8 Bulk Import Hardening (`H11`, `M10`, DDR-12)
- `ExcelRows`:
  - Nonaktifkan evaluasi formula (`$calculateFormulas = false`) di `read()`.
  - Terapkan batas kolom pada `readCell()` agar sheet berkolom lebar tidak memakan memori.
  - Guard daftar sheet kosong pada `listWorksheetNames()`.
- `ImportService`:
  - `validate()`: pastikan status `MEMERIKSA`; verifikasi ulang `$batch->user->is_active && $batch->user->can("import-{$batch->modul}")`; tutup handle file di `finally`; rekonsiliasi `total_baris` sesuai jumlah baris non-kosong sebenarnya (bila 0 baris data, tandai `GAGAL` dengan pesan jelas); hapus file mentah `$batch->path` setelah validasi selesai.
  - `confirm()`: pastikan file `path_hasil` masih ada di disk sebelum mengklaim `SIAP -> MEMPROSES`.
  - `commit()`: pastikan status `MEMPROSES`; verifikasi ulang `is_active` & izin uploader; tulis seluruh baris hasil akhir (termasuk error/duplikat yang muncul pada fase commit) ke file temporer lalu `rename` atomik menimpa `path_hasil`.
  - `prune()`: lakukan update atomik `whereKey($id)->where('status', SIAP)->update(['status' => KEDALUWARSA, 'path_hasil' => null]) === 1` **sebelum** menghapus file (mencegah race dengan `confirm()`). Tambahkan pembersihan file disk (`path` & `path_hasil`) untuk batch `SELESAI` / `GAGAL` yang melewati `expire_days` (tanpa mengubah status historisnya).
  - `lines()`: bungkus `fclose()` dalam `try/finally` dan lewati baris kosong / JSON gagal decode.
- `ImportController`:
  - `show()`: bila `?batch={id}` tidak ditemukan di 20 riwayat terbaru, cari langsung di `ImportBatch::where('user_id', $request->user()->id)->find($id)`.
  - `errors()`: kembalikan 404 / pesan ramah bila `path_hasil` sudah dibersihkan atau `jumlah_error === 0`.
- `AsetImporter`:
  - Cek `Unit` scope **sebelum** cek duplikat global `(kode_barang, nomor_register)` (menutup oracle lintas unit), sambil tetap mempertahankan cek duplikat sebelum cek `no_dokumen` (mempertahankan kontrak `ImportAsetTest:106`).
  - Bungkus `ExcelDate::excelToDateTimeObject()` dalam `try/catch`; tolak angka `< 1`, angka di luar rentang serial Excel wajar (`1` s.d. `73050`), dan angka bulat 4 digit menyerupai tahun (`1900`–`2100`) dengan pesan error eksplisit.
  - Batasi `nomor_register <= 4294967295`.
  - Lacak nomor register yang akan di-assign otomatis per `kode_barang` selama fase preview (`$autoRegisterNext[$kode]`), sehingga kombinasi baris register kosong + baris register eksplisit dalam satu file menghasilkan keputusan konsisten antara preview dan commit.
- `KategoriImporter`:
  - Ketika baris subkategori (`Kategori=X, Subkategori=Y`) muncul lebih dulu dan induk `X` belum ada di DB, catat key induk `x|` di `$seen` agar baris parent-only (`Kategori=X, Subkategori=''`) di bawahnya langsung terdeteksi konsisten sejak preview.
- `PegawaiImporter`: validasi `filter_var($email, FILTER_VALIDATE_EMAIL)` bila kolom `Email Dinas` diisi.
- `resources/js/Pages/Import/Index.tsx`: saat `batch.status === 'memproses'`, gunakan `batch.jumlah_baru` sebagai penyebut progress bar (dan fallback ke `batch.total_baris` saat `memeriksa`).

### 2.9 PHP 8.5 & CLI Media Commands (`M1`, `M2`, DDR-13)
- `ThumbnailService`: hapus `imagedestroy($src)` & `imagedestroy($dst)`; tambah guard `extension_loaded('gd')` & `$width > 0 && $height > 0`; tambah helper `exists(string $originalPath, int $width = self::DEFAULT_SIZE, int $height = self::DEFAULT_SIZE): bool`.
- `GenerateThumbnails`: hormati `--force` (lewati path yang sudah punya thumbnail bila `! $this->option('force')`), lewati berkas non-gambar (mis. `.pdf`), dan gunakan `lazy()` / `pluck()` alih-alih `all()`.
- `SyncAssetPhotos`: validasi format `drive_id` (`/^[A-Za-z0-9_-]{10,128}$/`), validasi isi respons sebagai gambar nyata (`@getimagesizefromstring($body)` dengan MIME di `['image/jpeg', 'image/png', 'image/webp']`) **sebelum** menghapus foto lama (`--overwrite`) atau menyimpan file, dan tentukan ekstensi file sesuai MIME sebenarnya.

---

## 3. Rencana Verifikasi

- Tiap task dijalankan dengan TDD (tulis test merah → verifikasi gagal → implementasi minimal → verifikasi hijau → commit).
- Verifikasi akhir Wave 2:
  1. `vendor/bin/pint` pada seluruh file PHP yang dimodifikasi pada branch.
  2. Seluruh test baru Wave 2 + test regresi seluruh modul terkait (termasuk `AssetImportSpreadsheetValidationTest` dengan 331 baris data asli).
  3. `npm run build` (`tsc && vite build`) exit code 0.
