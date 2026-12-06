<?php

namespace App\Console\Commands;

use App\Models\AssetPhoto;
use App\Models\Pegawai;
use App\Models\User;
use App\Services\ThumbnailService;
use Illuminate\Console\Command;

class GenerateThumbnails extends Command
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    protected $signature = 'sibima:generate-thumbnails {--force : Generate ulang thumbnail meskipun sudah ada}';

    protected $description = 'Generate thumbnail WebP ringan (96x96) untuk semua foto aset, pegawai, dan pengguna';

    public function handle(ThumbnailService $thumbnails): int
    {
        $this->info('Memulai pembuatan thumbnail foto (Aset, Pegawai, Pengguna)...');

        $paths = AssetPhoto::whereNotNull('path')->pluck('path')
            ->merge(Pegawai::whereNotNull('foto_profile')->pluck('foto_profile'))
            ->merge(User::whereNotNull('foto_profile')->pluck('foto_profile'))
            ->unique()
            ->filter(fn (string $path) => in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true))
            ->values();
        $total = $paths->count();

        if ($total === 0) {
            $this->info('Tidak ada foto yang perlu diproses.');

            return self::SUCCESS;
        }

        $this->info("Ditemukan {$total} berkas foto unik untuk dibuatkan thumbnail.");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $success = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($paths as $path) {
            if (! $this->option('force') && $thumbnails->exists($path)) {
                $skipped++;
                $bar->advance();

                continue;
            }

            $generated = $thumbnails->generate($path);
            if ($generated) {
                $success++;
            } else {
                $failed++;
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Foto Diproses', $total],
                ['Thumbnail Berhasil Dibuat', $success],
                ['Dilewati (Thumbnail Sudah Ada)', $skipped],
                ['Gagal / Berkas Tidak Ada di Disk', $failed],
            ]
        );

        return self::SUCCESS;
    }
}
