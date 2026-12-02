# Spesifikasi Desain: Manual Book SIBIMA (Format PPTX Slidebook 16:9)

**Tanggal:** 2 Desember 2026  
**Status:** Menunggu Review Spesifikasi  
**Versi Dokumen Target:** v1.0  
**Output Utama:** `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx`  
**Cakupan Tahap Ini:** Versi `.pptx` terlebih dahulu (ekspor `.pdf` dapat dilakukan kapan saja di tahap berikutnya atau langsung dari PowerPoint).

---

## 1. Ringkasan, Konsep & Audiens

### 1.1 Tujuan
Menyusun **Buku Panduan Pengguna (Manual Book) resmi SIBIMA** — *Sistem Informasi Barang Milik Daerah* untuk **Kecamatan Sagulung, Pemerintah Kota Batam** (meliputi Kantor Kecamatan Sagulung dan 6 Kelurahan binaan: Sagulung Kota, Sungai Binti, Sungai Langkai, Sungai Lekop, Sungai Pelunggut, dan Tembesi).

Dokumen dirancang dalam format **PPTX Slidebook 16:9** sehingga memenuhi dua kebutuhan sekaligus:
1. **Referensi operasional harian & dokumen serah terima** yang rapi, visual-first, dan mudah diedit oleh staf instansi di Microsoft PowerPoint.
2. **Materi sosialisasi / Bimbingan Teknis (Bimtek)** di mana tangkapan layar aplikasi web SIBIMA tampil lega dan jelas pada layar maupun proyektor.

### 1.2 Strategi Satu Buku Lengkap (*Master Manual*)
Seluruh modul SIBIMA (17 menu dalam 5 grup navigasi, 6 role sistem bawaan + RBAC dinamis, dan 10 alur persetujuan) dirangkum dalam satu buku terpadu dengan mekanisme navigasi cepat:
- **Role Badge** di pojok kanan atas setiap slide konten:
  - `Semua Peran` (warna abu netral `#475569` / `#F1F5F9`)
  - `Admin Unit` (warna Sapphire `#1E40AF` / `#EFF6FF`) — Admin Kecamatan & Admin Kelurahan
  - `Pimpinan / Approver` (warna Hijau Emerald `#047857` / `#ECFDF5`) — Camat, Lurah, Kasubag
  - `Super Admin` (warna Navy gelap `#0F173E` / `#E2E8F0`) — Administrator sistem
- **Peta Baca Cepat per Peran** pada Slide 5 yang langsung mengarahkan tiap peran ke bab relevan melalui hyperlink slide internal.
- **Pemisahan Modul Teknis**: Seluruh pengaturan sistem (Pengguna, Role, Alur Persetujuan, Log Aktivitas) ditempatkan di **Bab 9** agar tidak mengganggu alur baca operator harian.

### 1.3 Gaya Bahasa & Pengisian Identitas Resmi
- **Gaya Bahasa**: **Semi-Formal Instruktif** — sopan kedinasan, menggunakan kalimat aktif langsung pada tindakan (contoh: *"Klik tombol Tambah Aset, pilih subkategori, lalu klik Simpan"*), dan 100% menyamakan istilah dengan label tombol/menu aktual di antarmuka SIBIMA.
- **Data Resmi Terisi Otomatis**:
  - Nama Aplikasi: **SIBIMA — Sistem Informasi Barang Milik Daerah**
  - Instansi: **Pemerintah Kota Batam — Kecamatan Sagulung**
  - Lambang Resmi: `docs/Lambang_Kota_Batam.png`
  - Versi Dokumen: **v1.0**
- **Placeholder Editable Resmi (khusus Cover & Lembar Pengesahan)**:
  Ditempatkan sebagai *text box* terpisah yang jelas di PowerPoint agar klien mudah menggantinya tanpa merusak layout:
  - `[Nama Camat Sagulung]` & `[NIP 19xxxxxxxxxxxxxxxx]`
  - `[Nama Kasubag Umum & Kepegawaian]` & `[NIP 19xxxxxxxxxxxxxxxx]`
  - `[Tanggal Pengesahan, mis. ... Desember 2026]`
  - `[https://sibima.sagulung.batam.go.id]` (URL produksi aplikasi)

---

## 2. Format Kanvas, Grid & 6 Pola Layout Slide (16:9)

### 2.1 Spesifikasi Kanvas & Safe Area
- **Ukuran Slide**: Widescreen 16:9 standar — `13.333 × 7.500 inci` (`1920 × 1080` rasio).
- **Margin Luar**: Kiri `0.60 in`, Kanan `0.60 in` (lebar area konten efektif = `12.133 in`).
- **Zona Header** (`y = 0.25 in` s.d. `0.95 in`):
  - Kiri atas: Breadcrumb kecil (contoh: `BAB 02 · DATA ASET BMD & QR`, `8.5 pt` Uppercase `#1E40AF`) diikuti Judul Slide (`19–21 pt` Bold `#0F173E`).
  - Kanan atas: 1–2 *Role Badge* berbentuk persegi panjang sudut halus (`radius 0.06 in`).
  - Garis pemisah horizontal tipis `#E2E8F0` (`0.75 pt`) pada `y = 0.98 in`.
- **Zona Konten Utama**: `y = 1.12 in` s.d. `6.95 in` (tinggi bersih `5.83 in`).
- **Zona Footer** (`y = 7.05 in` s.d. `7.38 in`):
  - Garis tipis `#E2E8F0` pada `y = 7.02 in`.
  - Kiri: `SIBIMA — Buku Panduan Pengguna  |  Kecamatan Sagulung, Pemerintah Kota Batam` (`8.5 pt` `#64748B`).
  - Kanan: `Hal. XX / 61` (`8.5 pt` SemiBold `#475569`).
  - *Pengecualian*: Slide 1 (Cover) dan Slide 61 (Penutup) tidak menampilkan header/footer bar standar agar tampil penuh dan bersih.
- **Aturan Anti-Sesak**:
  - Maksimal **1 layar/proses utama** per slide.
  - Maksimal **4–6 langkah instruksi pendek** per kolom kanan.
  - Ruang kosong (*whitespace*) minimal 20% agar nyaman di layar maupun saat dicetak.

### 2.2 Enam Pola Tata Letak (*Slide Archetypes*)

| Kode | Nama Archetype | Komposisi Koordinat (`inci`) | Digunakan Untuk |
|---|---|---|---|
| **A1** | **Cover & Section Divider** | *Cover*: Panel kiri Civic Navy (`x=0, w=4.45`) + Lambang Kota Batam; area kanan putih (`x=4.95, w=7.78`).<br>*Divider Bab*: Kanvas putih bersih (`#FFFFFF`), blok tipis `#F8FAFC` di kiri, angka bab besar `01–11` (`54 pt`, `#DBEAFE`), garis aksen vertikal `#1E40AF`, judul bab, daftar sub-topik, dan *Role Badge*. | Slide 1 (Cover) dan 11 Slide Pembatas Bab |
| **A2** | **Split Annotated Screen** | Kiri (`x=0.60, y=1.18, w=7.45, h=4.66` — rasio tepat `16:10` / `1440×900`): Screenshot SIBIMA berbingkai tipis `1 pt #E2E8F0` + native pin angka `① ② ③` & kotak sorotan.<br>Kanan (`x=8.32, y=1.18, w=4.41`): Langkah bernomor yang cocok 1-ke-1 dengan pin + 1 Callout Box (Tips/Penting) di bagian bawah (`y=5.65..6.85`). | Panduan form, detail layar, profil, cetak QR, login, persetujuan |
| **A3** | **Wide Screen + Bottom Strip** | Atas (`x=0.60, y=1.15, w=12.13, h=3.95` — proporsional tanpa crop kolom): Screenshot layar lebar (tabel/dashboard/laporan) + pin anotasi.<br>Bawah (`y=5.25..6.88`): 3–4 kartu keterangan sejajar horizontal yang cocok dengan pin `①–④`. | Dashboard, Daftar Aset, Laporan Analitik, Matriks Role, Log Aktivitas |
| **A4** | **Process Flowchart** | Area diagram utama (`x=0.60, y=1.20, w=12.13, h=4.15`): Kotak peran & tahapan berbentuk native rounded shapes + panah transisi + badge status semantik (`Draft`, `Menunggu`, `Disetujui`, `Ditolak`).<br>Strip bawah (`y=5.55..6.88`): Efek otomatis sistem terhadap data aset & catatan aturan bisnis. | Flowchart 10 alur persetujuan (Penerimaan, Mutasi, Pengembalian, Permohonan, Rusak/Hilang) |
| **A5** | **Reference & Matrix Table** | Tabel bersih penuh lebar (`x=0.60, y=1.22, w=12.13`) dengan header Civic Navy `#0F173E` teks putih, baris zebra `#FFFFFF`/`#F8FAFC`, garis horizontal tipis `#E2E8F0`, dan sel padding lega. | Pengesahan, Daftar Isi, Peta Baca & Matriks Hak Akses, 6 Jenis Mutasi, FAQ, Glosarium |
| **A6** | **End-to-End Storyboard** | 4 kartu tahapan horizontal (`w=2.82 in` per kartu, gap `0.28 in`) dihubungkan panah Sapphire, masing-masing menampilkan: nomor tahap, badge peran pelaksana, menu yang dibuka, aksi inti, dan hasil sistem. | Skenario End-to-End (Bab 10) |

---

## 3. Identitas Visual & Sistem Tipografi

Mengacu pada filosofi **"Civic Authority & Operational Clarity"** dari [PANDUAN_DESAIN_UI_UX_SIBIMA.md](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/docs/PANDUAN_DESAIN_UI_UX_SIBIMA.md) dan token warna aktual [theme.css](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/resources/css/theme.css), dengan pendekatan **Civic Editorial Modern** (dominan putih bersih agar hemat tinta cetak namun tetap berwibawa).

### 3.1 Palet Warna

| Token | Hex | Penggunaan |
|---|---|---|
| `civicNavy` | `#0F173E` | Panel cover kiri, judul slide, header tabel utama, badge Super Admin |
| `sapphire` | `#1E40AF` | Aksen garis bab, pin anotasi lingkaran (`① ② ③`), highlight kotak fokus, link aktif |
| `sapphireLight` | `#DBEAFE` | Nomor bab watermark pada divider, border callout info |
| `softTint` | `#EFF6FF` | Background callout **Tips**, background badge Admin Unit, sel sorotan |
| `canvasWhite` | `#FFFFFF` | Latar utama seluruh slide konten & divider |
| `surfaceSlate` | `#F8FAFC` | Latar kartu sekunder, baris zebra tabel, bingkai luar screenshot |
| `borderLight` | `#E2E8F0` | Garis pemisah header/footer, border kartu dan tabel |
| `textPrimary` | `#0F172A` | Teks isi langkah, nilai tabel utama |
| `textSecondary` | `#475569` | Subjudul slide, deskripsi pendukung |
| `textMuted` | `#64748B` | Footer, keterangan gambar, metadata |
| `successFg / Bg` | `#047857` / `#ECFDF5` | Status *Disetujui / Baik / Selesai*, badge Pimpinan |
| `warningFg / Bg` | `#B45309` / `#FFFBEB` | Status *Menunggu / Rusak Ringan*, callout **Penting / Aturan Sistem** |
| `dangerFg / Bg` | `#B91C1C` / `#FEF2F2` | Status *Ditolak / Rusak Berat*, peringatan field terkunci / penghapusan |
| `neutralFg / Bg` | `#4B5563` / `#F3F4F6` | Status *Hilang / Draft*, badge Semua Peran |

### 3.2 Tipografi & Antisipasi Lintas-Perangkat

| Elemen | Font Family | Ukuran | Weight | Line Spacing |
|---|---|---|---|---|
| Judul Cover Utama | `Plus Jakarta Sans` | `36 pt` | Bold | `1.15` |
| Subjudul Cover | `Inter` | `15 pt` | Regular | `1.35` |
| Nomor Bab (Divider) | `Plus Jakarta Sans` | `54 pt` | Bold | `1.00` |
| Judul Bab (Divider) | `Plus Jakarta Sans` | `26 pt` | Bold | `1.20` |
| Judul Slide | `Plus Jakarta Sans` | `20 pt` | Bold | `1.15` |
| Subjudul / Pengantar 1 baris | `Inter` | `11 pt` | Regular | `1.30` |
| Langkah Instruksi & Body | `Inter` | `10.5 pt` | Regular / SemiBold (nama tombol) | `1.35` |
| Header Tabel | `Inter` | `9.5 pt` | Bold | `1.20` |
| Isi Tabel & Callout | `Inter` | `9.5 pt` | Regular / Medium | `1.30` |
| Kode Barang BMD, Register, URL | `Consolas` | `9.5 pt` | Regular | `1.25` |
| Pin Anotasi (`1`, `2`, `3`) | `Inter` | `10 pt` | Bold (putih di lingkaran `#1E40AF`) | `1.00` |
| Role Badge & Footer | `Inter` | `8.5 pt` | SemiBold / Regular | `1.10` |

**Mitigasi Kompatibilitas Font PowerPoint:**
1. Seluruh *text box* diberi ruang napas (*buffer*) lebar/tinggi ~10–12% sehingga teks tidak terpotong atau meluber walau klien membuka `.pptx` di komputer Windows yang belum memasang `Plus Jakarta Sans` / `Inter` (jatuh ke Calibri/Segoe UI).
2. Untuk kode BMD/URL dipakai `Consolas` yang tersedia bawaan di semua Windows.
3. Disertakan catatan singkat pada Slide 2 (atau README internal) bahwa untuk tampilan 100% identik di komputer lain, font gratis `Plus Jakarta Sans` & `Inter` dapat di-install atau di-embed lewat *File → Options → Save → Embed fonts in the file*.

### 3.3 Aturan Visual Anti-Slop
- Dilarang memakai gradien dekoratif mencolok, *drop shadow* berat, atau kartu bertumpuk di dalam kartu.
- Radius sudut komponen konsisten (`0.06–0.08 in`), garis border halus (`0.75–1 pt`).
- Anotasi pada screenshot (lingkaran bernomor `① ② ③` dan kotak sorotan garis putus-putus/solid `#1E40AF`) dibuat sebagai **native PowerPoint shapes** di atas layer gambar PNG bersih — bukan dibakar permanen ke piksel gambar — sehingga klien tetap dapat menggeser atau mengubah anotasi jika suatu hari mengganti screenshot.

---

## 4. Kerangka Lengkap 11 Bab (61 Slide)

Seluruh 61 slide memetakan 100% fitur aktual SIBIMA sesuai [navigation.ts](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/resources/js/config/navigation.ts), [web.php](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/routes/web.php), [DETAIL_RBAC_SISTEM.md](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/docs/DETAIL_RBAC_SISTEM.md), dan [WorkflowDefaults.php](file:///c:/Users/abdulaziz/Documents/pribadi/SIBIMA/app/Support/WorkflowDefaults.php).

### Bagian Awal — Identitas & Navigasi (Slide 1–5)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 1 | Cover Resmi Manual Book SIBIMA | A1 | — | Panel Civic Navy + `Lambang_Kota_Batam.png`, judul besar, subjudul Kecamatan Sagulung, Versi 1.0, tahun & placeholder URL produksi |
| 2 | Lembar Pengesahan & Kontrol Dokumen | A5 | `Semua Peran` | Tabel versi dokumen (`v1.0`), tujuan distribusi, serta blok pengesahan editable (`[Nama Camat Sagulung]`, `[Nama Kasubag]`, NIP, tanggal) |
| 3 | Daftar Isi | A5 | `Semua Peran` | Daftar 11 Bab + rentang halaman dengan **hyperlink internal PowerPoint** langsung menuju slide pembatas tiap bab |
| 4 | Tentang SIBIMA & Wilayah Kerja | A5 | `Semua Peran` | Profil singkat SIBIMA, manfaat operasional, peta struktur 1 Kantor Kecamatan Sagulung + 6 Kelurahan binaan |
| 5 | Peta Baca Cepat per Peran & Matriks Hak Akses | A5 | `Semua Peran` | Matriks 6 role bawaan (`Super Admin`, `Kasubag`, `Camat`, `Admin Kec.`, `Admin Kel.`, `Lurah`), cakupan unit (`Semua / Binaan / Sendiri`), dan rute bab prioritas per peran (klik-able) |

### Bab 1 — Memulai & Pengenalan Antarmuka (Slide 6–10)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 6 | **Bab 01:** Memulai & Pengenalan Antarmuka | A1 | `Semua Peran` | Divider Bab 1 + 4 topik utama |
| 7 | Masuk Aplikasi (Login) & Lupa Kata Sandi | A2 | `Semua Peran` | Screenshot `/login` (anotasi Email/NIP, Kata Sandi + toggle mata, Ingat Saya, Lupa Kata Sandi) + catatan pemulihan sandi & pembatasan percobaan login |
| 8 | Anatomi Layar Utama & Navigasi Sidebar | A3 | `Semua Peran` | Screenshot layar utama dengan sidebar lengkap (anotasi 5 grup menu: Utama, Data Master, Transaksi, Laporan, Pengaturan; badge Kotak Persetujuan; ikon Notifikasi & menu Profil) |
| 9 | Dashboard Eksekutif & Ringkasan Aset | A3 | `Semua Peran` | Screenshot `/dashboard` (Camat/Kasubag view): Banner Persetujuan Tertunda, 4 Kartu KPI, Grafik Donut Kondisi, Grafik Kategori, Sebaran Unit & Tren Aktivitas |
| 10 | Profil Akun, Sesi Aktif & Pusat Notifikasi | A2 | `Semua Peran` | Screenshot `/profile` + inset `/notifikasi`: ubah foto, nama, email, kata sandi, kelola sesi perangkat aktif, dan tandai notifikasi dibaca |

### Bab 2 — Data Master: Katalog Aset BMD & Label QR (Slide 11–18)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 11 | **Bab 02:** Katalog Aset BMD & Label QR | A1 | `Admin Unit` `Semua Peran` | Divider Bab 2 + 7 topik utama |
| 12 | Daftar Aset BMD: Pencarian, Filter & Pengurutan | A3 | `Semua Peran` | Screenshot `/assets`: kolom pencarian real-time (Nama/Kode Barang/Dokumen), filter Kategori/Unit/Kondisi, pengurutan kolom, pagination, tombol aksi |
| 13 | Menambah Aset Baru | A2 | `Admin Unit` | Screenshot `/assets/create`: pilih Subkategori level 2, Kode Barang BMD, Nama/Merk, Tanggal & Nilai Perolehan/Buku, No. Dokumen, unggah multi-foto (maks 10 foto, 5MB) |
| 14 | Halaman Detail Aset & Timeline Riwayat | A2 | `Semua Peran` | Screenshot `/assets/{id}`: galeri foto fisik, identitas BMD lengkap, unit & pemegang saat ini, serta timeline riwayat mutasi & perubahan aset |
| 15 | Mengubah Data Aset & Aturan Field Terkunci | A2 | `Admin Unit` | Screenshot `/assets/{id}/edit`: field deskriptif yang boleh diubah vs kotak peringatan **field terkunci otomatis** (`unit`, `kondisi`, `status`, `pemegang` hanya berubah via transaksi disetujui) |
| 16 | Mencetak Stiker Label QR (Satuan & Massal) | A2 | `Admin Unit` | Screenshot pemilihan cetak label QR & pratinjau cetak (`/assets/labels/print/{ticket}`): Lambang Kota Batam, QR token unik, Kode Barang & Register, antrean cetak batch |
| 17 | Scan QR Code via Kamera Browser | A2 | `Semua Peran` | Screenshot `/scan` (desktop + bingkai mobile `390×844`): izin kamera browser, arahkan ke stiker QR, hasil langsung membuka lembar detail aset di lapangan |
| 18 | Impor & Ekspor Massal Excel | A2 | `Admin Unit` | Screenshot `/import/aset`: alur 4 tahap (Unduh Template → Unggah Excel → Pemeriksaan `Memeriksa`/`Siap dikonfirmasi` & unduh file error jika gagal → Konfirmasi Impor) + tombol Ekspor Excel (berlaku serupa untuk Kategori & Pegawai) |

### Bab 3 — Data Master: Kategori Aset & Data Pegawai (Slide 19–22)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 19 | **Bab 03:** Kategori Aset & Data Pegawai | A1 | `Admin Unit` `Pimpinan / Approver` | Divider Bab 3 + 3 topik utama |
| 20 | Manajemen Kategori Aset (2-Level) | A2 | `Admin Unit` `Pimpinan / Approver` | Screenshot `/asset-categories`: struktur Kategori Induk & Subkategori, tambah/ubah/hapus kategori (kelola penuh oleh Kasubag/Super Admin; lihat oleh unit), catatan bahwa aset hanya dapat dihubungkan ke Subkategori |
| 21 | Manajemen Data Pegawai & Inventaris Dipegang | A2 | `Admin Unit` | Screenshot `/pegawais` & `/pegawais/{id}`: daftar pegawai per unit, tambah/ubah profil pegawai (NIP, Pangkat/Golongan, Jabatan, PNS/PPPK), melihat daftar aset yang sedang dipegang |
| 22 | Membuat Akun Login dari Data Pegawai | A2 | `Pimpinan / Approver` `Super Admin` | Screenshot tombol & form pembuatan akun pada `/pegawais/{id}`: menghubungkan data pegawai ke akun SIBIMA (Kasubag/Super Admin), pemilihan 1 role, dan batas delegasi hak akses |

### Bab 4 — Penerimaan Aset Baru (Slide 23–26)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 23 | **Bab 04:** Penerimaan Aset Baru | A1 | `Admin Unit` `Pimpinan / Approver` | Divider Bab 4 + 3 topik utama |
| 24 | Alur Persetujuan Penerimaan Aset | A4 | `Admin Unit` `Pimpinan / Approver` | Flowchart `Draft (Admin Kec.) → Diajukan → Step 1: Verifikasi Kasubag → Step 2: Persetujuan Camat → Aset Otomatis Masuk Katalog & Tercatat di Riwayat` |
| 25 | Membuat & Mengedit Draft Berita Acara Penerimaan | A2 | `Admin Unit` | Screenshot `/penerimaan-aset/create`: nomor surat, tanggal, rekanan/sumber, tambah multi-item aset beserta Kode Barang & Nomor Register, simpan sebagai **Draft** vs langsung **Ajukan** |
| 26 | Memantau Detail Penerimaan & Efek Persetujuan | A2 | `Admin Unit` `Pimpinan / Approver` | Screenshot `/penerimaan-aset/{id}`: daftar item diterima, progres langkah persetujuan, edit/hapus hanya saat Draft, serta pembentukan otomatis entri aset setelah disetujui final |

### Bab 5 — Mutasi & Pengembalian Aset (Slide 27–32)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 27 | **Bab 05:** Mutasi & Pengembalian Aset | A1 | `Admin Unit` `Pimpinan / Approver` | Divider Bab 5 + 5 topik utama |
| 28 | Panduan Memilih 6 Jenis Mutasi & Pengembalian | A5 | `Admin Unit` | Tabel keputusan kapan memilih: (1) Kec → Kel, (2) Antar-Kelurahan, (3) Retur Kel → Kec, (4) Internal Kecamatan, (5) Internal Kelurahan, (6) Pengembalian ke Inventaris |
| 29 | Flowchart Mutasi Lintas Unit (3 Alur) | A4 | `Admin Unit` `Pimpinan / Approver` | Diagram persetujuan berjenjang: Kec→Kel (4 tahap: Kasubag → Camat → Admin Kel. Tujuan → Lurah Tujuan), Antar-Kel (3 tahap: Lurah Asal → Admin Kel. Tujuan → Lurah Tujuan), Retur Kel→Kec (4 tahap: Lurah Asal → Admin Kec. → Kasubag → Camat) |
| 30 | Flowchart Mutasi Internal & Pengembalian Aset | A4 | `Admin Unit` `Pimpinan / Approver` | Diagram persetujuan 1 tahap: Mutasi Internal Kecamatan (Camat), Mutasi Internal Kelurahan (Lurah), Pengembalian ke Inventaris (Atasan Unit) + efek pelepasan/penggantian pemegang aset |
| 31 | Cara Mengajukan Mutasi / Pengembalian Aset | A2 | `Admin Unit` | Screenshot `/asset-mutations/create` + Modal Pemilih Aset (`AssetSelectModal`): pilih jenis mutasi, cari & centang aset, tentukan unit/pegawai tujuan, alasan/nomor dokumen, klik Ajukan |
| 32 | Memantau Detail Mutasi & Penguncian Aset | A2 | `Admin Unit` `Pimpinan / Approver` | Screenshot `/asset-mutations/{id}`: pelacakan progres persetujuan per tahap, catatan bahwa aset berstatus *Dalam Proses Mutasi* terkunci dari transaksi ganda sampai selesai/ditolak/dibatalkan |

### Bab 6 — Permohonan Aset & Lapor Rusak/Hilang (Slide 33–38)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 33 | **Bab 06:** Permohonan Aset & Lapor Rusak/Hilang | A1 | `Admin Unit` `Pimpinan / Approver` | Divider Bab 6 + 5 topik utama |
| 34 | Permohonan Aset: Pegawai vs Unit & Alur Persetujuan | A4 | `Admin Unit` `Pimpinan / Approver` | Perbandingan Permohonan Pegawai (1 unit untuk pegawai → Atasan Unit) vs Permohonan Unit (kebutuhan jumlah barang kelurahan → Kasubag), lanjut ke tahap Pemenuhan & Penutupan |
| 35 | Membuat, Memenuhi (*Fulfill*) & Menutup Permohonan | A2 | `Admin Unit` `Pimpinan / Approver` | Screenshot `/asset-requests/create` & `/asset-requests/{id}`: input permohonan, proses pemenuhan oleh pemegang izin `permohonan.fulfill`, serta penutupan permohonan (`close`) |
| 36 | Lapor Rusak / Hilang: Jenis Kondisi & Alur Persetujuan | A4 | `Admin Unit` `Pimpinan / Approver` | Kategori kondisi (`Rusak Ringan`, `Rusak Berat`, `Hilang`) + Flowchart `Pengajuan Admin Unit → Persetujuan Atasan Unit (Camat/Lurah) → Pembaruan Otomatis Kondisi/Status Aset` |
| 37 | Cara Membuat Laporan Aset Rusak / Hilang | A2 | `Admin Unit` | Screenshot `/asset-reports/create`: pilih aset melalui modal pemilih, pilih jenis insiden/kondisi, isi kronologi/keterangan & bukti, klik Ajukan Laporan |
| 38 | Memantau Riwayat Permohonan & Laporan Insiden | A3 | `Admin Unit` `Pimpinan / Approver` | Screenshot `/asset-requests` & `/asset-reports`: filter berdasarkan status/jenis/urutan, membaca badge status, dan membuka halaman detail tindak lanjut |

### Bab 7 — Kotak Persetujuan (*Approval Inbox*) (Slide 39–42)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 39 | **Bab 07:** Kotak Persetujuan (*Approval Inbox*) | A1 | `Pimpinan / Approver` | Divider Bab 7 + 3 topik utama |
| 40 | Mengenal Kotak Persetujuan & Indikator Antrean | A3 | `Pimpinan / Approver` | Screenshot `/persetujuan`: badge angka antrean di sidebar, daftar pengajuan menunggu tindakan user yang sedang login, filter jenis transaksi, klik menuju detail |
| 41 | Menyetujui (*Approve*) & Menolak (*Reject*) Pengajuan | A2 | `Pimpinan / Approver` | Screenshot panel aksi persetujuan di halaman detail: meninjau lampiran/item, mengisi catatan persetujuan atau alasan penolakan wajib, dan aturan sistem bahwa pengaju tidak dapat menyetujui pengajuannya sendiri |
| 42 | Membatalkan Pengajuan & Mengalihkan Approver (*Reassign*) | A2 | `Admin Unit` `Pimpinan / Approver` | Penjelasan + screenshot tombol **Batalkan** (hanya pengaju saat status masih *Pending*) dan fitur **Alihkan Approver** (khusus pemegang izin `persetujuan.reassign` saat pejabat berhalangan) |

### Bab 8 — Laporan & Rekapitulasi Excel (Slide 43–46)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 43 | **Bab 08:** Laporan & Rekapitulasi Excel | A1 | `Semua Peran` | Divider Bab 8 + 3 topik utama |
| 44 | Laporan Aset & Unduh Excel | A3 | `Semua Peran` | Screenshot `/laporan-aset`: filter unit/kategori/kondisi, kartu ringkasan KPI, grafik donut & tren, tabel ringkasan/detail, serta tombol **Unduh Excel** sesuai filter aktif |
| 45 | Laporan Mutasi & Unduh Excel | A3 | `Semua Peran` | Screenshot `/laporan-mutasi`: filter rentang tanggal, jenis mutasi, status & unit, grafik tren mutasi, tabel rekapitulasi, dan ekspor Excel |
| 46 | Laporan Rusak & Hilang & Unduh Excel | A3 | `Semua Peran` | Screenshot `/laporan-rusak-hilang`: pemantauan aset bermasalah untuk kebutuhan audit/penghapusan BMD, grafik distribusi kondisi, dan unduh laporan Excel |

### Bab 9 — Administrasi & Pengaturan Sistem (Slide 47–52)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 47 | **Bab 09:** Administrasi & Pengaturan Sistem | A1 | `Super Admin` | Divider Bab 9 + 5 topik utama |
| 48 | Prinsip RBAC Dinamis & Perlindungan Akses | A4 | `Super Admin` | Diagram formula `Otorisasi = Permission AND Cakupan Unit (Semua / Binaan / Unit Sendiri)` + aturan batas delegasi dan pengaman `AccessGuard` (minimal 1 admin aktif tetap ada) |
| 49 | Pengaturan Pengguna (Users) | A2 | `Super Admin` | Screenshot `/pengaturan/users` & `/pengaturan/users/{id}/edit`: ubah role (1 role per user), izin langsung tambahan, *unit scope override*, reset kata sandi, aktif/nonaktifkan akun (otomatis keluarkan sesi) |
| 50 | Pengaturan Role & Matriks Hak Akses | A3 | `Super Admin` | Screenshot `/pengaturan/roles` & `/pengaturan/roles/{id}/edit`: perbedaan role sistem vs role kustom, pengaturan `unit_scope`, penanda Pimpinan Unit (`unit_head_of`), dan centang permission per grup |
| 51 | Pengaturan Alur Persetujuan (10 Workflow) | A2 | `Super Admin` | Screenshot `/pengaturan/alur` & `/pengaturan/alur/{id}/edit`: ubah urutan tahapan, pilih tipe approver (`Role` + cakupan, `User` tertentu, atau `Atasan Unit`), catatan snapshot (hanya berlaku untuk pengajuan baru), dan tombol **Reset ke Default** |
| 52 | Log Aktivitas & *Diff Inspector* | A3 | `Super Admin` | Screenshot `/pengaturan/log-aktivitas` + inset modal `DiffInspectorModal`: filter modul/aksi/pelaku/tanggal, membaca perbandingan nilai lama vs nilai baru, catatan retensi 90 hari & khusus Super Admin |

### Bab 10 — Contoh Skenario End-to-End (Slide 53–55)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 53 | **Bab 10:** Contoh Skenario End-to-End | A1 | `Semua Peran` | Divider Bab 10 + 2 skenario praktik lengkap |
| 54 | Skenario 1: Siklus Aset Baru Masuk hingga Label QR | A6 | `Admin Unit` `Pimpinan / Approver` | 4 tahap storyboard: (1) Admin Kec. input BAST Penerimaan → (2) Kasubag & Camat setujui di Kotak Persetujuan → (3) Admin Kec. cetak & tempel stiker QR → (4) Verifikasi fisik lewat Scan QR HP |
| 55 | Skenario 2: Distribusi Kelurahan hingga Pelaporan Insiden | A6 | `Admin Unit` `Pimpinan / Approver` | 4 tahap storyboard: (1) Admin Kel. ajukan Permohonan Unit → (2) Mutasi Kec→Kel (4 tahap persetujuan) → (3) Insiden kerusakan → Lapor Rusak & Approve Lurah → (4) Unduh Laporan Rusak & Hilang Excel |

### Bab 11 — FAQ, Troubleshooting & Glosarium (Slide 56–61)
| # | Judul Slide | Archetype | Peran | Konten & Sumber Visual |
|---:|---|---|---|---|
| 56 | **Bab 11:** FAQ, Troubleshooting & Glosarium | A1 | `Semua Peran` | Divider Bab 11 + panduan cepat masalah umum & istilah |
| 57 | FAQ & Solusi: Login, Akun & Hak Akses | A5 | `Semua Peran` | Tabel Masalah → Penyebab → Solusi: lupa kata sandi, pesan kredensial salah / rate limit, menu tertentu tidak muncul, akun tiba-tiba keluar (dinonaktifkan), data kelurahan lain tidak tampil |
| 58 | FAQ & Solusi: Transaksi, Impor Excel & Scan QR | A5 | `Semua Peran` | Tabel Masalah → Penyebab → Solusi: field unit/kondisi terkunci saat edit aset, tombol Setujui tidak tampil (pengaju sama dengan approver), baris error saat impor Excel, kamera QR diblokir browser |
| 59 | Glosarium Istilah BMD & Organisasi | A5 | `Semua Peran` | Definisi ringkas: SIBIMA, BMD, Kode Barang BMD, Nomor Register, BAST, Nilai Perolehan vs Nilai Buku, Unit Induk & Kelurahan Binaan, Pemegang Aset |
| 60 | Glosarium Istilah Transaksi, Alur & Sistem | A5 | `Semua Peran` | Definisi ringkas: Mutasi Lintas Unit, Mutasi Internal, Retur, Pengembalian ke Inventaris, Approver, *Reassign*, Snapshot Alur, RBAC, *Unit Scope*, *Diff Inspector* |
| 61 | Penutup & Informasi Dukungan Teknis | A1 | `Semua Peran` | Halaman penutup bersih dengan Lambang Kota Batam, ringkasan kanal bantuan internal (placeholder editable Kontak Admin Kecamatan Sagulung / Email / Jam Layanan), dan nomor versi dokumen `v1.0` |

---

## 5. Arsitektur Produksi & Strategi Screenshot

### 5.1 Prinsip Isolasi (Zero Dampak ke Aplikasi & Data Riil)
1. **Tidak mengubah dependency aplikasi**: Root `package.json` dan `composer.json` tidak disentuh. Seluruh skrip generator ditempatkan di folder terisolasi `scripts/manual-book/` dengan `package.json` internal tersendiri (`pptxgenjs`, `playwright-core`) dan `scripts/manual-book/node_modules/` serta cache screenshot dimasukkan ke `.gitignore`.
2. **Tidak menyentuh database MySQL dev/prod**: Pengambilan screenshot menjalankan instance server Laravel lokal temporer pada port `127.0.0.1:8099` yang diarahkan ke berkas SQLite sementara (`storage/app/manual-book-demo.sqlite`). Berkas SQLite dihapus setelah tangkapan layar selesai.
3. **100% Data Contoh Aman Privasi**: Tidak menggunakan `PegawaiSeeder` (yang membaca `docs/ABSENN STAF PNS DAN PPPK.xlsx`). Sebaliknya, dibuat seeder khusus `database/seeders/ManualBookDemoSeeder.php` (hanya dipanggil eksplisit oleh skrip capture, tidak masuk `DatabaseSeeder`) berisi data sintetis realistis Kecamatan Sagulung:
   - 7 unit resmi dari `UnitSeeder` (Kecamatan Sagulung + 6 Kelurahan) dan struktur kategori resmi dari `AssetCategorySeeder`.
   - 6 akun demo dengan nama jabatan realistis fiktif (`Drs. Hendra Wijaya`, `Rina Kurniawati, S.AP`, dll., domain `@sagulung.example.go.id`).
   - 18 pegawai fiktif (NIP dummy 18 digit berformat sah, kombinasi PNS & PPPK tersebar di kecamatan dan 6 kelurahan).
   - 28 aset BMD realistis (kendaraan dinas, komputer/laptop, AC, meubelair, printer, peralatan kantor) lintas unit dan kondisi (`baik`, `rusak_ringan`, `rusak_berat`, `hilang`) lengkap dengan foto ilustrasi kategori bersih yang dihasilkan otomatis secara lokal via PHP GD ke `storage/app/public/manual-book-demo/` (tanpa bergantung jaringan eksternal) serta `asset_histories`.
   - Transaksi lengkap dalam berbagai status: Berita Acara Penerimaan (Draft, Pending, Approved), Mutasi (Kec→Kel, Antar-Kel, Internal, Pengembalian — Pending & Approved), Permohonan Aset (Pegawai & Unit — Pending, Approved, Fulfilled), Laporan Rusak/Hilang (Pending & Approved), Notifikasi aktif, dan Log Aktivitas (`created` + `updated` dengan diff nilai lama vs baru yang bermakna).

### 5.2 Pipeline Pengambilan Screenshot & Pembangunan PPTX

```
[1] Seed SQLite Ephemeral (ManualBookDemoSeeder)
          │
          ▼
[2] Start Laravel Server Temporer (127.0.0.1:8099)
          │
          ▼
[3] Playwright Capture (Chromium lokal %LOCALAPPDATA%\ms-playwright)
    - Desktop 1440×900 @2x PNG (~36 layar)
    - Mobile  390×844  @2x PNG (Scan QR)
    - Auto-login sesuai peran per halaman
          │
          ▼
[4] Build PPTX Modular (scripts/manual-book/build-pptx.mjs + pptxgenjs)
    - 6 Archetype Layout + Header/Footer/Role Badges
    - Native Editable Callout Pins (① ② ③) & Highlight Boxes
    - Native Flowchart Shapes + Internal Slide Hyperlinks
    - Output: docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx
          │
          ▼
[5] Visual QA (PowerPoint COM export slide → PNG sementara → inspeksi visual)
    - Cek overflow teks, ketepatan posisi pin anotasi, kontras & kerapian tabel
    - Bersihkan artefak sementara (SQLite, PNG QA)
```

### 5.3 Struktur Direktori Skrip Generator
- `database/seeders/ManualBookDemoSeeder.php` — Seeder sintetis aman privasi untuk kebutuhan screenshot manual book.
- `scripts/manual-book/package.json` — Dependency terisolasi (`pptxgenjs`, `playwright-core`).
- `scripts/manual-book/capture.mjs` — Orkestrator login & tangkap layar seluruh rute SIBIMA ke `scripts/manual-book/screenshots/` (gitignored).
- `scripts/manual-book/config/theme.mjs` — Token warna, skala font, dimensi grid & margin 16:9.
- `scripts/manual-book/lib/layout.mjs` — Komponen reusable 6 archetype, header/footer, role badge, pin anotasi native, kotak callout, tabel standar, dan blok flowchart.
- `scripts/manual-book/content/` — Data slide terpecah rapi per kelompok bab (`part0-intro.mjs`, `part1-core.mjs`, `part2-master.mjs`, `part3-transactions.mjs`, `part4-reports-admin.mjs`, `part5-scenarios-faq.mjs`).
- `scripts/manual-book/build-pptx.mjs` — Merakit seluruh 61 slide menjadi `docs/Manual_Book_SIBIMA_Kecamatan_Sagulung_v1.0.pptx`.
- `scripts/manual-book/qa-export.ps1` — Skrip PowerShell COM memakai Microsoft PowerPoint lokal untuk mengekspor slide ke PNG temporer saat verifikasi visual.

---

## 6. Kriteria Keberhasilan & Verifikasi

Manual book dinyatakan selesai dan siap diserahkan ke klien apabila seluruh kriteria berikut terpenuhi:
1. **Kelengkapan Konten**: Tepat 61 slide yang mencakup 100% menu aktual SIBIMA, 10 alur persetujuan, dan seluruh 6 bagian pelengkap yang disepakati.
2. **Keaslian & Privasi Visual**: Seluruh screenshot berasal dari aplikasi SIBIMA lokal yang berjalan nyata, tajam tanpa distorsi rasio, dan nol data pribadi pegawai riil (NIP/email asli) tampil di gambar.
3. **Editabilitas Penuh di PowerPoint**: Seluruh teks, placeholder pengesahan, pin anotasi (`① ② ③`), kotak sorotan, tabel, dan blok flowchart berupa elemen native PowerPoint yang bisa langsung diedit klien.
4. **Hyperlink & Navigasi Valid**: Tautan pada Daftar Isi (Slide 3) dan Peta Baca Cepat (Slide 5) mengarah tepat ke slide pembatas bab tujuan, dan penomoran `Hal. XX / 61` konsisten di seluruh slide.
5. **Lolos Inspeksi Visual**: Hasil render slide melalui Microsoft PowerPoint diverifikasi secara visual — tidak ada teks terpotong, elemen bertumpuk, atau pin anotasi meleset dari tombol/area target pada screenshot.
6. **Kebersihan Repositori**: Database MySQL lokal dan `package.json`/`composer.json` root tidak berubah; file sementara (SQLite demo, folder screenshot, PNG QA) tidak ikut ter-commit.
