<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\Contracts\AssetRepositoryInterface;
use App\Support\DocumentSequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class AssetService
{
    public const DESCRIPTIVE_FIELDS = [
        'kode_barang',
        'nama_aset',
        'category_id',
        'merk_type',
        'tanggal_perolehan',
        'sumber_perolehan',
        'nilai_perolehan',
        'nilai_buku',
        'no_dokumen',
        'keterangan',
    ];

    public function __construct(private readonly AssetRepositoryInterface $assets) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function create(array $data, array $photos, User $actor): Asset
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $photos, $actor, &$storedPaths) {
                $accessible = $actor->accessibleUnitIds();
                $canChooseUnit = $actor->unit_id === null || $accessible === null || count($accessible) > 1;

                if ($canChooseUnit && isset($data['unit_id']) && $data['unit_id'] !== '') {
                    $unit = Unit::find((int) $data['unit_id']);

                    if ($unit === null || ! $actor->canAccessUnit($unit)) {
                        throw new InvalidArgumentException('Anda tidak memiliki akses untuk unit kerja tersebut.');
                    }

                    $unitId = $unit->id;
                } else {
                    $unitId = $actor->unit_id;
                }

                if ($unitId === null) {
                    throw new InvalidArgumentException('Unit kerja aset wajib ditentukan.');
                }

                $nomorRegister = DocumentSequence::next(
                    "asset_register:{$data['kode_barang']}",
                    $this->assets->maxRegisterNumber($data['kode_barang']),
                );

                $asset = $this->assets->create([
                    ...Arr::only($data, self::DESCRIPTIVE_FIELDS),
                    'kondisi' => $data['kondisi'],
                    'unit_id' => $unitId,
                    'status' => AssetStatus::Aktif,
                    'nomor_register' => $nomorRegister,
                ]);

                $this->storePhotos($asset, $photos, $storedPaths);

                $asset->histories()->create([
                    'event' => 'dibuat',
                    'unit_id' => $asset->unit_id,
                    'current_holder_id' => null,
                    'kondisi' => $asset->kondisi,
                    'user_id' => $actor->id,
                ]);

                return $asset;
            });
        } catch (Throwable $e) {
            $this->cleanupPaths($storedPaths);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function update(Asset $asset, array $data, array $photos): Asset
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($asset, $data, $photos, &$storedPaths) {
                $locked = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
                $attributes = Arr::only($data, self::DESCRIPTIVE_FIELDS);

                if (isset($attributes['kode_barang']) && $attributes['kode_barang'] !== $locked->kode_barang) {
                    $attributes['nomor_register'] = DocumentSequence::next(
                        "asset_register:{$attributes['kode_barang']}",
                        $this->assets->maxRegisterNumber($attributes['kode_barang']),
                    );
                }

                $this->assets->update($locked, $attributes);
                $this->storePhotos($locked, $photos, $storedPaths);
                $asset->setRawAttributes($locked->getAttributes());

                return $locked;
            });
        } catch (Throwable $e) {
            $this->cleanupPaths($storedPaths);

            throw $e;
        }
    }

    public function deletePhoto(AssetPhoto $photo): void
    {
        $path = $photo->path;
        $photo->delete();
        $this->cleanupPaths([$path]);
    }

    /**
     * Path dikumpulkan lewat referensi agar pemanggil tetap bisa membersihkan berkas yang sudah tersimpan bila loop gagal di tengah.
     *
     * @param  list<UploadedFile>  $photos
     * @param  list<string>  $storedPaths
     */
    private function storePhotos(Asset $asset, array $photos, array &$storedPaths): void
    {
        $thumbnails = app(ThumbnailService::class);

        foreach ($photos as $photo) {
            $path = $photo->store("assets/{$asset->id}", 'public');
            $storedPaths[] = $path;
            $thumbnails->generate($path);
            $asset->photos()->create(['path' => $path]);
        }
    }

    /** @param  list<string>  $paths */
    private function cleanupPaths(array $paths): void
    {
        $thumbnails = app(ThumbnailService::class);

        foreach ($paths as $path) {
            $thumbnails->deleteThumbnails($path);
            Storage::disk('public')->delete($path);
        }
    }
}
