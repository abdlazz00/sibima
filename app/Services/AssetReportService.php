<?php

namespace App\Services;

use App\Enums\AssetReportStatus;
use App\Enums\AssetReportType;
use App\Enums\AssetStatus;
use App\Enums\Kondisi;
use App\Models\Asset;
use App\Models\AssetReport;
use App\Models\User;
use App\Support\DocumentSequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class AssetReportService
{
    public const MAX_PHOTOS = 10;

    public function __construct(private readonly ApprovalWorkflowService $workflow) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function create(array $data, array $photos, User $actor): AssetReport
    {
        $type = AssetReportType::from($data['jenis']);

        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $photos, $actor, $type, &$storedPaths) {
                $asset = Asset::whereKey($data['asset_id'])->lockForUpdate()->firstOrFail();

                if (! $actor->canAccessUnit($asset->unit)) {
                    throw new InvalidArgumentException('Aset ini bukan milik unit Anda.');
                }

                if ($asset->status !== AssetStatus::Aktif) {
                    throw new InvalidArgumentException('Aset sedang dalam proses mutasi dan tidak dapat dilaporkan rusak/hilang sebelum proses mutasi selesai atau dibatalkan.');
                }

                if ($asset->kondisi === Kondisi::Hilang) {
                    throw new InvalidArgumentException('Aset ini sudah dilaporkan hilang.');
                }

                $kondisiBaru = $this->resolveKondisiBaru($type, $data['kondisi_baru'] ?? null, $asset);

                if (AssetReport::where('asset_id', $asset->id)->where('status', AssetReportStatus::Pending)->exists()) {
                    throw new InvalidArgumentException('Aset ini masih punya laporan yang menunggu persetujuan.');
                }

                if ($type === AssetReportType::Rusak && count($photos) < 1) {
                    throw new InvalidArgumentException('Laporan rusak wajib menyertakan minimal 1 foto.');
                }

                if (count($photos) > self::MAX_PHOTOS) {
                    throw new InvalidArgumentException('Maksimal '.self::MAX_PHOTOS.' foto per laporan.');
                }

                $report = AssetReport::create([
                    'nomor_laporan' => $this->nextNumber(),
                    'asset_id' => $asset->id,
                    'unit_id' => $asset->unit_id,
                    'pegawai_id' => $asset->current_holder_id,
                    'jenis' => $type,
                    'kondisi_baru' => $kondisiBaru,
                    'tanggal_kejadian' => $data['tanggal_kejadian'],
                    'kronologi' => $data['kronologi'],
                    'status' => AssetReportStatus::Pending,
                    'created_by' => $actor->id,
                ]);

                $this->workflow->submit($report, 'lapor_rusak_hilang', $actor);

                $thumbnails = app(ThumbnailService::class);
                foreach ($photos as $photo) {
                    $path = $photo->store("asset-reports/{$report->id}", 'public');
                    $storedPaths[] = $path;
                    $thumbnails->generate($path);
                    $report->photos()->create(['path' => $path]);
                }

                return $report;
            });
        } catch (Throwable $e) {
            $thumbnails = app(ThumbnailService::class);
            foreach ($storedPaths as $path) {
                $thumbnails->deleteThumbnails($path);
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }
    }

    private function resolveKondisiBaru(AssetReportType $type, ?string $requested, Asset $asset): Kondisi
    {
        if ($type === AssetReportType::Hilang) {
            return Kondisi::Hilang;
        }

        $kondisi = Kondisi::tryFrom($requested ?? '');

        if (! in_array($kondisi, [Kondisi::RusakRingan, Kondisi::RusakBerat], true)) {
            throw new InvalidArgumentException('Pilih kondisi baru: rusak ringan atau rusak berat.');
        }

        if ($kondisi->severity() <= $asset->kondisi->severity()) {
            throw new InvalidArgumentException(
                "Kondisi aset sekarang ({$asset->kondisi->label()}) sudah sama atau lebih buruk dari {$kondisi->label()}."
            );
        }

        return $kondisi;
    }

    private function nextNumber(): string
    {
        $year = now()->year;
        $prefix = "LP/{$year}/";

        $last = AssetReport::where('nomor_laporan', 'like', $prefix.'%')
            ->orderByRaw('LENGTH(nomor_laporan) DESC')
            ->orderByDesc('nomor_laporan')
            ->value('nomor_laporan');

        $existingMax = $last === null ? 0 : (int) substr($last, strlen($prefix));
        $next = DocumentSequence::next("asset_report:{$year}", $existingMax);

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
