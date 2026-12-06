<?php

namespace App\Services;

use App\Contracts\WorkflowEffect;
use App\Enums\AssetStatus;
use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\BeritaAcaraPenerimaan;
use App\Repositories\Contracts\AssetRepositoryInterface;
use App\Support\DocumentSequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PenerimaanAsetEffect implements WorkflowEffect
{
    public function __construct(private readonly AssetRepositoryInterface $assets) {}

    public function apply(Model $approvable): void
    {
        if (! $approvable instanceof BeritaAcaraPenerimaan) {
            throw new InvalidArgumentException('PenerimaanAsetEffect hanya berlaku untuk BeritaAcaraPenerimaan.');
        }

        DB::transaction(function () use ($approvable) {
            $approvable->load('items.category');
            $noDokumenSeq = 0;

            foreach ($approvable->items as $item) {
                if ($item->asset_ids !== null) {
                    throw new InvalidArgumentException("Barang \"{$item->nama_aset}\" pada Berita Acara ini sudah pernah dicatat menjadi aset.");
                }

                if ($item->kondisi_awal === Kondisi::Hilang) {
                    throw new InvalidArgumentException("Kondisi awal barang \"{$item->nama_aset}\" tidak boleh berstatus hilang.");
                }

                $category = $item->category;

                if (blank($category->code)) {
                    throw new InvalidArgumentException(
                        "Kategori \"{$category->name}\" belum punya kode BMD. Isi dulu lewat halaman Kategori Aset."
                    );
                }

                // 1. Resolve single kode_barang for this entire item line
                $kodeBarang = $this->assets->findExistingKodeBarang($item->category_id, $item->nama_aset);

                if ($kodeBarang === null) {
                    $suffix = DocumentSequence::next(
                        "asset_kode_suffix:{$category->code}",
                        $this->assets->maxKodeBarangSuffix($category->code),
                    );
                    $kodeBarang = $category->code.'.'.str_pad((string) $suffix, 3, '0', STR_PAD_LEFT);
                }

                // 2. Reserve contiguous starting register numbers atomically
                $startRegister = DocumentSequence::reserve(
                    "asset_register:{$kodeBarang}",
                    (int) $item->jumlah_unit,
                    $this->assets->maxRegisterNumber($kodeBarang),
                );

                $assetIds = [];

                // 3. Create each physical unit with SAME kode_barang and INCREMENTAL nomor_register
                for ($i = 0; $i < $item->jumlah_unit; $i++) {
                    do {
                        $noDokumenSeq++;
                        $noDokumen = $approvable->no_berita_acara.'-'.str_pad((string) $noDokumenSeq, 3, '0', STR_PAD_LEFT);
                    } while (Asset::where('no_dokumen', $noDokumen)->exists());

                    $nomorRegister = $startRegister + $i;

                    $asset = $this->assets->create([
                        'kode_barang' => $kodeBarang,
                        'nomor_register' => $nomorRegister,
                        'nama_aset' => $item->nama_aset,
                        'merk_type' => $item->merk_type,
                        'category_id' => $item->category_id,
                        'unit_id' => $approvable->unit_id,
                        'kondisi' => $item->kondisi_awal,
                        'status' => AssetStatus::Aktif,
                        'tanggal_perolehan' => $approvable->tanggal_penerimaan,
                        'sumber_perolehan' => $approvable->sumber_perolehan,
                        'nilai_perolehan' => $item->nilai_per_unit,
                        'nilai_buku' => $item->nilai_per_unit,
                        'no_dokumen' => $noDokumen,
                    ]);

                    $asset->histories()->create([
                        'event' => 'diterima',
                        'unit_id' => $asset->unit_id,
                        'current_holder_id' => null,
                        'kondisi' => $asset->kondisi,
                        'user_id' => $approvable->created_by,
                    ]);

                    $assetIds[] = $asset->id;
                }

                $item->update(['asset_ids' => $assetIds]);
            }
        });
    }
}
