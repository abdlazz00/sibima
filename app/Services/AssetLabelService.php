<?php

namespace App\Services;

use App\Models\Asset;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AssetLabelService
{
    public const SIZES = [
        'kecil' => [
            'width' => 80,
            'height' => 20,
            'per_row' => 2,
            'logo_col' => 14,
            'qr_col' => 18,
            'logo_height' => 11.5,
            'qr' => 16.2,
            'brand_font' => 5.5,
            'header_font' => 6.6,
            'header_height' => 4.4,
            'body_font' => 5.2,
            'kv_pad' => 0.15,
            'label_pct' => 28,
            'colon_pct' => 4,
            'name_limit' => 38,
        ],
        'besar' => [
            'width' => 94,
            'height' => 25,
            'per_row' => 2,
            'logo_col' => 16,
            'qr_col' => 22,
            'logo_height' => 14.5,
            'qr' => 20.2,
            'brand_font' => 6.6,
            'header_font' => 8.2,
            'header_height' => 5.4,
            'body_font' => 6.2,
            'kv_pad' => 0.2,
            'label_pct' => 29,
            'colon_pct' => 4,
            'name_limit' => 48,
        ],
    ];

    private static ?string $cachedLogoUri = null;

    public function __construct(private readonly QrCodeService $qr) {}

    /** @param Collection<int, Asset> $assets */
    public function html(Collection $assets, string $size): string
    {
        $dims = self::SIZES[$size] ?? self::SIZES['kecil'];
        $dims['info_col'] = $dims['width'] - $dims['logo_col'] - $dims['qr_col'];
        $dims['logo_pct'] = round(($dims['logo_col'] / $dims['width']) * 100, 2);
        $dims['qr_pct'] = round(($dims['qr_col'] / $dims['width']) * 100, 2);
        $dims['info_pct'] = round(100 - $dims['logo_pct'] - $dims['qr_pct'], 2);
        $dims['body_height'] = round($dims['height'] - $dims['header_height'], 2);
        $dims['value_pct'] = 100 - $dims['label_pct'] - $dims['colon_pct'];

        $labels = $assets->map(fn (Asset $asset): array => [
            'asset' => $asset,
            'kode' => "{$asset->kode_barang} / {$asset->registerLabel()}",
            'name' => Str::limit($asset->nama_aset, $dims['name_limit']),
            'tahun' => $asset->tanggal_perolehan ? date('Y', strtotime((string) $asset->tanggal_perolehan)) : '-',
            'nilai' => $this->formatNilai($asset->nilai_perolehan),
            'qr' => $this->qr->forAsset($asset, $size === 'besar' ? 150 : 120),
        ]);

        return view('pdf.asset-labels', [
            'rows' => $labels->chunk($dims['per_row']),
            'dims' => $dims,
            'logo' => $this->logoDataUri(),
        ])->render();
    }

    /** @param Collection<int, Asset> $assets */
    public function pdf(Collection $assets, string $size): string
    {
        $html = $this->html($assets, $size);

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function formatNilai(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '-';
        }

        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function logoDataUri(): ?string
    {
        if (self::$cachedLogoUri !== null) {
            return self::$cachedLogoUri;
        }

        $path = public_path('images/lambang-kota-batam.png');
        if (! is_file($path)) {
            return null;
        }

        $pngBytes = $this->downscaleLogoPng($path, 180) ?? @file_get_contents($path);
        if (! is_string($pngBytes) || $pngBytes === '') {
            return null;
        }

        self::$cachedLogoUri = 'data:image/png;base64,'.base64_encode($pngBytes);

        return self::$cachedLogoUri;
    }

    private function downscaleLogoPng(string $path, int $maxHeight): ?string
    {
        if (! function_exists('imagecreatefrompng') || ! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $source = @imagecreatefrompng($path);
        if ($source === false) {
            return null;
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);

        if ($srcW <= 0 || $srcH <= 0 || $srcH <= $maxHeight) {
            return null;
        }

        $targetH = $maxHeight;
        $targetW = max(1, (int) round(($srcW / $srcH) * $targetH));

        $resized = imagecreatetruecolor($targetW, $targetH);
        if ($resized === false) {
            return null;
        }

        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
        imagefilledrectangle($resized, 0, 0, $targetW, $targetH, $transparent);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

        ob_start();
        $ok = imagepng($resized, null, 6);
        $bytes = ob_get_clean();

        return ($ok && is_string($bytes) && $bytes !== '') ? $bytes : null;
    }
}
