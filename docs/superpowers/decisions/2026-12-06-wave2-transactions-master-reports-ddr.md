# Design Decision Record (DDR) — Wave 2: Integritas Transaksional, Master Data, Laporan & Bulk Import/Export

Tanggal: 2026-12-06
Branch: `fix/wave2-transactions-master-reports` (dari `staging` @ `9a484ec`)
Spec terkait: `docs/superpowers/specs/2026-12-06-wave2-transactions-master-reports-design.md`

Dokumen ini melanjutkan nomor DDR dari Wave 1 (`DDR-01` s.d. `DDR-06`) untuk mencatat seluruh keputusan arsitektur dan kontrak data pada Wave 2 beserta alternatif yang ditolak dan dampaknya di masa depan.

---

## DDR-07: Blokir Lapor Rusak/Hilang untuk Aset Berstatus `DalamProses`

- **Status:** Diterima — **Menggantikan (Supersedes)** `tests/Feature/AssetReportServiceTest.php:68` (2026-12-06)
- **Konteks:** Sebelumnya `AssetReportController::create()`, `AssetReportService::create()`, dan `AssetReportEffect::apply()` mengizinkan pelaporan rusak/hilang pada aset yang sedang berstatus `AssetStatus::DalamProses` (terkunci dalam pengajuan mutasi). Jika laporan `rusak` disetujui lebih dulu, `AssetMutationEffect` tetap mengeksekusi mutasi aset yang kondisinya baru berubah menjadi `RusakBerat` tanpa persetujuan ulang; sebaliknya jika mutasi disetujui lebih dulu, laporan tertinggal gagal di `AssetReportEffect` karena `unit_id` sudah berpindah.
- **Keputusan:** Terapkan invarian **satu transaksi aktif per aset**: pelaporan rusak/hilang hanya diizinkan pada aset berstatus `AssetStatus::Aktif` (ditegakkan di form `create()`, `AssetReportService::create()`, dan `AssetReportEffect::apply()`). Sebagai pengaman tambahan, `AssetMutation::release()` hanya mereset baris yang benar-benar masih berstatus `DalamProses`.
- **Alternatif yang ditolak:**
  - *Tetap izinkan pelaporan saat `DalamProses` dengan guard parsial:* Menyisakan skenario mutasi selesai dengan kondisi aset yang berbeda dari saat diajukan serta membingungkan approver mengenai unit mana yang bertanggung jawab.
- **Konsekuensi:** Jika aset rusak atau hilang sebelum serah-terima mutasi selesai, pengajuan mutasi harus dibatalkan atau ditolak terlebih dahulu (status kembali `Aktif`), baru diajukan laporan rusak/hilang. Test lama `AssetReportServiceTest::it('still allows reporting an asset that is dalam_proses')` diperbarui untuk menguji penolakan.

---

## DDR-08: Penomoran Transaksi & Register Atomik via Tabel `document_sequences`

- **Status:** Diterima (2026-12-06)
- **Konteks:** `AssetReportService::nextNumber()` (`LP/YYYY/NNNN`) dan `AssetRequestService::nextNumber()` (`PM/YYYY/NNNN`) memakai `ORDER BY nomor DESC` yang rusak secara leksikografis setelah nomor `9999` (`'9999' > '10000'`), dan memakai `lockForUpdate()` pada range kosong (gagal mengunci di `READ COMMITTED` atau memicu gap-lock deadlock di InnoDB `REPEATABLE READ`). Pola race yang sama terjadi pada `EloquentAssetRepository::maxRegisterNumber()`, `maxKodeBarangSuffix()`, dan `AssetRequestService::fulfillUnit()` (`count() + 1`).
- **Keputusan:** Perkenalkan satu tabel ringan `document_sequences` (`key` string primary key, `last_number` unsignedBigInteger) bersama helper `App\Support\DocumentSequence::next(string $key, int $existingMax = 0): int`. Helper memastikan baris kunci ada (`insertOrIgnore`), menguncinya dengan `lockForUpdate()`, lalu mengambil `max($row->last_number, $existingMax) + 1`. Format nomor tetap dipertahankan (`LP/YYYY/0001`, `PM/YYYY/0001`, `MUT/{nomor}/{seq}`, `nomor_register`).
- **Alternatif yang ditolak:**
  - *Hanya perbaiki `ORDER BY LENGTH(...) DESC` tanpa tabel sequence:* Masih gagal menserialisasi transaksi pertama tiap tahun atau `kode_barang` baru saat range masih kosong.
  - *Gunakan `Cache::lock()` saja:* Membutuhkan driver cache terdistribusi yang tidak selalu tersedia pada semua instalasi/environment tes, serta tidak mengikuti rollback transaksi DB.
- **Konsekuensi:** Aman di MySQL 8/MariaDB maupun SQLite `:memory:`, bebas gap-lock deadlock pada range kosong, bebas bentrok saat migrasi data lama atau factory di test (karena selalu menyinkronkan dengan `$existingMax`), dan otomatis menumbuhkan panjang digit (`10000`, `10001`, ...) secara konsisten.

---

## DDR-09: Resolusi Bentrok `no_dokumen` Penerimaan Aset & Penyimpanan File Aman Transaksi

- **Status:** Diterima (2026-12-06)
- **Konteks:** Kolom `assets.no_dokumen` bersifat UNIQUE secara global. Saat Berita Acara disetujui, `PenerimaanAsetEffect` membentuk `no_dokumen` sebagai `"{$no_berita_acara}-001"`, `"-002"`, dst. Jika sebelumnya sudah ada aset manual/impor dengan `no_dokumen` sama, persetujuan BA crash HTTP 500. Selain itu, `StoreBeritaAcaraRequest` tidak membatasi `jumlah_unit`, `items`, `nilai_per_unit`, dan masih mengizinkan `kondisi_awal = hilang`; `PenerimaanAsetController::update()`/`destroy()` juga belum mengunci row draft dan menghapus file di dalam transaksi.
- **Keputusan:**
  1. Pertahankan format default `"{$no_berita_acara}-001"`, `"-002"` (selaras `PenerimaanAsetEffectTest`), tetapi majukan urutan `$noDokumenSeq` bila kandidat sudah ada di tabel `assets`.
  2. Batasi `no_berita_acara` `max:90`, `items` `max:100`, `jumlah_unit` `max:500` (total unit per BA `<= 1000`), `nilai_per_unit` `max:9999999999999`, `dokumen` `max:10`, dan larang `kondisi_awal = hilang` pada penerimaan baru.
  3. Kunci baris BA dengan `lockForUpdate()` saat `update()`/`destroy()` untuk mencegah race ganda; hapus file lama hanya setelah transaksi DB berhasil dan hapus file baru di blok `catch` bila transaksi rollback.
- **Alternatif yang ditolak:**
  - *Ubah format `no_dokumen` menjadi UUID/random:* Merusak keterlacakan nomor Berita Acara di laporan BMD dan mematahkan kontrak `PenerimaanAsetEffectTest`.
  - *Ubah `assets.no_dokumen` menjadi non-UNIQUE:* Melanggar aturan integritas dokumen pengadaan BMD.
- **Konsekuensi:** Approval BA tidak pernah crash karena bentrok `no_dokumen` dari aset manual/impor, dan rollback transaksi tidak pernah merusak file eksisting maupun meninggalkan file yatim.

---

## DDR-10: Header `'Kode Kategori'` pada Excel Laporan Aset & Deduplikasi Nilai `AssetReportExcel`

- **Status:** Diterima (2026-12-06)
- **Konteks:** Pada `AssetRecapWorkbook`, kolom B berheader `'ID Aset'` padahal isinya kode kategori BMD (`1.3.2.05.02.04`), dan baris `TOTAL` dihitung lewat query `$recap->for()` terpisah dari daftar baris yang diekspor. Sementara itu, `AssetReportExcel` menjumlahkan `nilai_perolehan` & `nilai_buku` di setiap baris laporan tanpa deduplikasi per `asset_id` (menggandakan nilai aset yang dilaporkan berulang kali, bertentangan dengan `AssetReportRecapService`) dan mengisi kolom `'Kategori'` dengan nama subkategori.
- **Keputusan:**
  1. Di `AssetRecapWorkbook`, ubah header kolom B menjadi `'Kode Kategori'` dengan tetap mempertahankan isi kode BMD kategori, serta hitung total langsung dari koleksi `$assets` yang diekspor (menghapus pemanggilan `$recap->for()` yang redundan di `LaporanAsetController::unduh()`).
  2. Di `AssetReportExcel`, deduplikasi `nilai_perolehan` & `nilai_buku` per `asset_id` pada masing-masing bucket (`Total Semua Status` dan `Total Disetujui`) agar identik dengan `AssetReportRecapService`, dan tampilkan nama kategori induk (`asset.category.parent?->name ?? asset.category?->name`) pada kolom `'Kategori'`.
- **Alternatif yang ditolak:**
  - *Mengisi kolom B `AssetRecapWorkbook` dengan database PK `$asset->id`:* ID auto-increment internal tidak bermakna di dokumen KIB/SIMDA dan menghilangkan kode klasifikasi BMD dari ekspor.
- **Konsekuensi:** Angka rekap pada tampilan web dan file Excel 100% konsisten dan tidak bergeser oleh transaksi bersamaan. `AssetRecapWorkbookTest` diperbarui mengikuti header `'Kode Kategori'`.

---

## DDR-11: Netralisasi Formula Injection Excel via `quotePrefix` (`ReportSheetWriter` dan `TabularExcel`)

- **Status:** Diterima (2026-12-06); direvisi 2026-12-06 setelah code review (lihat Revisi di bawah)
- **Konteks:** Baik `ReportSheetWriter` (ekspor laporan resmi) maupun `TabularExcel` (ekspor data round-trip, template, dan `errorReport`) menulis sel teks dengan `DataType::TYPE_STRING`, tetapi teks yang diawali `=`, `+`, `-`, `@`, `\t`, atau `\r` tetap dapat tereksekusi sebagai formula bila pengguna mengedit sel lalu menekan Enter atau menyimpan ulang ke CSV. Namun, menambahkan awalan apostrof `'` secara menyeluruh pada `TabularExcel` akan merusak data sah seperti nomor telepon `+62...` dan mematahkan impor ulang (*round-trip*) pada `ExportTest` maupun upload ulang file `errorReport()`.
- **Keputusan:** Terapkan **split policy**:
  1. **Laporan baca-saja (`ReportSheetWriter`):** Nilai string yang diawali (setelah whitespace opsional) karakter `=`, `+`, `-`, `@`, `\t`, `\r` ditulis sebagai `DataType::TYPE_STRING` dengan `setQuotePrefix(true)`, nilai sel tidak diubah. Teks `-` saja (placeholder sel kosong) tidak ditandai.
  2. **Ekspor data round-trip, template & `errorReport` (`TabularExcel`):** Pertahankan nilai string literal dengan `DataType::TYPE_STRING` dan aktifkan `setQuotePrefix(true)` pada sel yang diawali karakter formula, sehingga aman saat dibuka/diedit di Excel tanpa merusak nilai saat diimpor kembali ke SIBIMA.
- **Alternatif yang ditolak:**
  - *Prefix `'` di semua file termasuk `TabularExcel`:* Merusak data round-trip (seperti `+62...`) dan mewajibkan strip apostrof berisiko di importer.
  - *Awalan `'` di nilai sel laporan baca-saja:* Awalan di nilai tetap tampil sebagai karakter literal di Excel karena `quotePrefix` sudah menyembunyikan apostrof, sehingga data tampil dan tersalin berubah.
- **Konsekuensi:** Laporan resmi baca-saja kebal CSV/spreadsheet formula injection (`AssetRecapWorkbookTest`, `MutationExcelTest`, dan `Wave2ReportsAndDashboardTest` memeriksa nilai utuh + `quotePrefix`), sementara fitur Ekspor→Impor ulang (`ExportTest` & `ImportExcelTest`) tetap 100% lossless.
- **Revisi (2026-12-06):** Keputusan awal menambah apostrof `'` di nilai sel laporan baca-saja selain `quotePrefix`. Code review menemukan apostrof itu tampil dobel di Excel dan ikut tersalin. Kini laporan baca-saja memakai `quotePrefix` saja, sama seperti `TabularExcel`. Risiko yang diterima: laporan yang dikonversi ke CSV atau dibuka di aplikasi spreadsheet yang mengabaikan atribut OOXML `quotePrefix` tidak lagi mendapat perlindungan tambahan dari awalan di nilai.

---

## DDR-12: Konsistensi `path_hasil` Fase Commit, Urutan Cek Unit Impor & Pembersihan File Batch

- **Status:** Diterima (2026-12-06)
- **Konteks:** Pada bulk import, error yang baru terjadi saat `commit()` tidak ditulis ke `path_hasil` sehingga laporan error kosong meski `jumlah_error > 0`. `prune()` menghapus file sebelum mengklaim status `SIAP -> KEDALUWARSA` (race dengan `confirm()`) dan tidak pernah menghapus file unggahan mentah maupun `path_hasil` milik batch `SELESAI`/`GAGAL`. Selain itu `AsetImporter` mengecek duplikat global sebelum cek unit (oracle lintas unit), mengevaluasi formula pada `.xlsx` unggahan, dan crash pada serial tanggal tidak valid.
- **Keputusan:**
  1. `ImportService::commit()` menulis hasil aktual fase commit ke file temporer lalu `rename` atomik ke `path_hasil`, sehingga `preview()` dan `errorReport()` selalu mencerminkan error commit sebenarnya.
  2. `ImportService::validate()` menghapus file mentah `.xlsx` (`$batch->path`) segera setelah validasi selesai; `prune()` melakukan update atomik `where('status', SIAP)->update(...) === 1` sebelum menghapus file, serta membersihkan `path_hasil` milik batch `SELESAI`/`GAGAL` yang melewati masa simpan `expire_days`.
  3. `AsetImporter::validate()` memvalidasi cakupan `Unit` sebelum cek duplikat global `(kode_barang, nomor_register)` (namun tetap mempertahankan cek duplikat sebelum cek `no_dokumen` sesuai kontrak re-upload `ImportAsetTest:106`), menolak serial tanggal tak wajar/tahun mentah dalam `try/catch`, dan menonaktifkan evaluasi formula di `ExcelRows::read()`.
- **Alternatif yang ditolak:**
  - *Menyimpan file `.xlsx` mentah selamanya:* Menumpuk storage lokal tanpa manfaat karena `commit()` hanya membaca `path_hasil`.
  - *Melewati validasi unit sebelum duplikat:* Membocorkan keberadaan `(kode_barang, nomor_register)` unit lain kepada operator kelurahan.
- **Konsekuensi:** Tidak ada error tersembunyi pasca-commit, penggunaan disk import tetap terkelola, dan impor aman dari crash formula/tanggal maupun oracle lintas unit.

---

## DDR-13: Penghapusan Dead Code `AssetMutation::photos()` & Validasi Byte Gambar Nyata pada `SyncAssetPhotos`

- **Status:** Diterima (2026-12-06)
- **Konteks:** `AssetMutation` memiliki relasi `photos()`, eager-load di `show()`, dan UI galeri di `AssetMutations/Show.tsx`, padahal tidak ada jalur upload di `Create.tsx`, `StoreAssetMutationRequest`, maupun `AssetMutationService`, dan 0 test memakainya. Di sisi CLI media, `SyncAssetPhotos` menerima respons HTTP 200 apa pun (termasuk halaman HTML interstitial/error Google Drive), menyimpannya sebagai `.jpg`, dan pada mode `--overwrite` menghapus foto valid yang sudah ada.
- **Keputusan:**
  1. Hapus dead code `AssetMutation::photos()`, method tidak terpakai `AssetMutationRepository::findById()`, eager-load `'photos'` di `AssetMutationController::show()`, dan komponen galeri/lightbox mati di `AssetMutations/Show.tsx`.
  2. `SyncAssetPhotos` wajib memvalidasi format `drive_id` serta memverifikasi isi body melalui `@getimagesizefromstring($body)` (hanya terima MIME `image/jpeg`, `image/png`, `image/webp`) sebelum menghapus foto lama atau menulis ke disk, serta menggunakan ekstensi sesuai MIME asli.
- **Alternatif yang ditolak:**
  - *Membiarkan UI galeri `AssetMutation` tetap ada tanpa fitur upload:* Menambah query eager-load kosong di setiap halaman detail mutasi dan memperluas beban pemeliharaan UI mati.
  - *Cukup cek header `Content-Type` di `SyncAssetPhotos`:* Header dapat menipu atau berbeda dengan isi biner; inspeksi byte nyata lewat `getimagesizefromstring()` menjamin berkas benar-benar gambar yang valid untuk GD/browser.
- **Konsekuensi:** `SyncAssetPhotosCommandTest` diperbarui menggunakan byte JPEG asli (bukan string teks mentah), dan mutasi bebas dari kode mati serta bug fallback `oldHolder`.
