<?php

namespace App\Services;

use App\Imports\AsetImporter;
use App\Imports\Importer;
use App\Imports\KategoriImporter;
use App\Imports\PegawaiImporter;
use App\Jobs\ProcessImportJob;
use App\Models\ImportBatch;
use App\Models\User;
use App\Support\ExcelRows;
use App\Support\TabularExcel;
use Generator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

class ImportService
{
    public const MODUL = [
        'kategori' => KategoriImporter::class,
        'pegawai' => PegawaiImporter::class,
        'aset' => AsetImporter::class,
    ];

    public static function importer(string $modul): Importer
    {
        return app(self::MODUL[$modul]);
    }

    public function upload(string $modul, UploadedFile $file, User $user): ImportBatch
    {
        $importer = self::importer($modul);
        $disk = Storage::disk('local');
        $path = $file->store('imports', 'local');

        try {
            $header = ExcelRows::headers($disk->path($path), count($importer->headers()));
            $total = ExcelRows::totalRows($disk->path($path));
        } catch (Throwable) {
            $disk->delete($path);

            throw ValidationException::withMessages(['berkas' => 'Berkas tidak dapat dibaca. Pastikan berformat .xlsx.']);
        }

        $reject = function (string $message) use ($disk, $path) {
            $disk->delete($path);

            throw ValidationException::withMessages(['berkas' => $message]);
        };

        if (array_map('mb_strtolower', $header) !== array_map('mb_strtolower', $importer->headers())) {
            $reject('Header kolom tidak sesuai template. Unduh template terbaru lalu salin data Anda ke sana.');
        }

        if ($total === 0) {
            $reject('Berkas tidak berisi data.');
        }

        if ($total > config('import.max_rows')) {
            $reject("Berkas berisi {$total} baris, melebihi batas ".config('import.max_rows').' baris per impor.');
        }

        $batch = ImportBatch::create([
            'modul' => $modul,
            'user_id' => $user->id,
            'nama_berkas' => $file->getClientOriginalName(),
            'path' => $path,
            'total_baris' => $total,
        ]);

        ProcessImportJob::dispatch($batch->id, 'validate');

        return $batch;
    }

    /** Dry-run: semua baris divalidasi, hasilnya ditulis ke berkas JSON-lines; tidak ada data modul yang berubah. */
    public function validate(ImportBatch $batch): void
    {
        $disk = Storage::disk('local');

        if ($batch->status !== ImportBatch::MEMERIKSA) {
            return;
        }

        if (! $this->uploaderMayImport($batch)) {
            $disk->delete($batch->path);
            $this->markFailed($batch->id, 'Pengunggah tidak lagi berhak mengimpor modul ini.');

            return;
        }

        $importer = self::importer($batch->modul);
        $importer->begin($batch->user);

        $hasil = "imports/{$batch->id}-hasil.jsonl";
        $out = fopen($disk->path($hasil), 'w');
        $count = ['baru' => 0, 'duplikat' => 0, 'error' => 0];
        $done = 0;

        try {
            foreach (ExcelRows::chunks($disk->path($batch->path), $importer->headers(), config('import.chunk')) as $rows) {
                foreach ($rows as $no => $raw) {
                    $result = $importer->validate($raw);
                    $count[$result->status]++;

                    fwrite($out, json_encode([
                        'row' => $no, 'status' => $result->status, 'errors' => $result->errors,
                        'warning' => $result->warning, 'raw' => $raw,
                    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                }

                $done += count($rows);
                $batch->update(['progres' => $done]);
            }
        } finally {
            fclose($out);
        }

        $disk->delete($batch->path);

        if ($done === 0) {
            $disk->delete($hasil);
            $this->markFailed($batch->id, 'Berkas tidak berisi baris data.');

            return;
        }

        $batch->update([
            'status' => ImportBatch::SIAP,
            'path_hasil' => $hasil,
            'total_baris' => $done,
            'jumlah_baru' => $count['baru'],
            'jumlah_duplikat' => $count['duplikat'],
            'jumlah_error' => $count['error'],
            'progres' => $done,
        ]);
    }

    /** Klaim atomik: hanya satu pemanggil yang bisa memulai commit. */
    public function confirm(ImportBatch $batch): bool
    {
        $hasil = ImportBatch::whereKey($batch->id)->value('path_hasil');

        if ($hasil === null || ! Storage::disk('local')->exists($hasil)) {
            return false;
        }

        $claimed = ImportBatch::whereKey($batch->id)
            ->where('status', ImportBatch::SIAP)
            ->where('jumlah_baru', '>', 0)
            ->update(['status' => ImportBatch::MEMPROSES, 'progres' => 0]);

        if ($claimed === 1) {
            ProcessImportJob::dispatch($batch->id, 'commit');
        }

        return $claimed === 1;
    }

    /**
     * Tiap baris baru divalidasi ulang (data bisa berubah sejak pratinjau) dan disimpan
     * dalam transaksinya sendiri, sehingga satu baris gagal tidak membatalkan yang lain.
     */
    public function commit(ImportBatch $batch): void
    {
        if ($batch->status !== ImportBatch::MEMPROSES) {
            return;
        }

        if (! $this->uploaderMayImport($batch)) {
            $this->markFailed($batch->id, 'Pengunggah tidak lagi berhak mengimpor modul ini.');

            return;
        }

        $importer = self::importer($batch->modul);
        $importer->begin($batch->user);

        $masuk = 0;
        $duplikat = 0;
        $error = 0;
        $done = 0;
        $disk = Storage::disk('local');
        $tmp = $disk->path($batch->path_hasil).'.tmp';
        $out = fopen($tmp, 'w');

        try {
            foreach ($this->lines($batch) as $line) {
                if ($line['status'] === 'baru') {
                    $result = $importer->validate($line['raw']);
                    $line['status'] = $result->status;
                    $line['errors'] = $result->errors;
                    $line['warning'] = $result->warning;

                    if ($result->status === 'baru') {
                        try {
                            DB::transaction(fn () => $importer->save($result->data));
                            $masuk++;
                        } catch (Throwable $e) {
                            report($e);
                            $line['status'] = 'error';
                            $line['errors'] = [['kolom' => 'Baris', 'alasan' => 'Gagal disimpan; baris ini tidak diimpor.']];
                        }
                    }

                    if (++$done % config('import.chunk') === 0) {
                        $batch->update(['progres' => $done, 'jumlah_masuk' => $masuk]);
                    }
                }

                $duplikat += $line['status'] === 'duplikat' ? 1 : 0;
                $error += $line['status'] === 'error' ? 1 : 0;

                fwrite($out, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
            }
        } finally {
            fclose($out);
        }

        rename($tmp, $disk->path($batch->path_hasil));

        $batch->update([
            'status' => ImportBatch::SELESAI,
            'progres' => $batch->jumlah_baru,
            'jumlah_masuk' => $masuk,
            'jumlah_duplikat' => $duplikat,
            'jumlah_error' => $error,
        ]);
    }

    public function fail(int $batchId, Throwable $e): void
    {
        report($e);

        $this->markFailed($batchId, 'Proses impor gagal. Coba unggah ulang; bila berulang, hubungi administrator.');
    }

    private function markFailed(int $batchId, string $message): void
    {
        ImportBatch::whereKey($batchId)->update(['status' => ImportBatch::GAGAL, 'pesan' => $message]);
    }

    private function uploaderMayImport(ImportBatch $batch): bool
    {
        $user = $batch->user;

        return $user !== null && $user->is_active && $user->can("import-{$batch->modul}");
    }

    /** @return array{errors: list<array{baris: int, detail: list<array{kolom: string, alasan: string}>}>, peringatan: array<string, int>} */
    public function preview(ImportBatch $batch, int $limit = 50): array
    {
        $errors = [];
        $peringatan = [];

        foreach ($this->lines($batch) as $line) {
            if ($line['status'] === 'error' && count($errors) < $limit) {
                $errors[] = ['baris' => $line['row'], 'detail' => $line['errors']];
            }

            if ($line['status'] === 'baru' && $line['warning']) {
                $peringatan[$line['warning']] = ($peringatan[$line['warning']] ?? 0) + 1;
            }
        }

        return ['errors' => $errors, 'peringatan' => $peringatan];
    }

    /** Laporan dibuat saat diminta dari berkas hasil, bukan disimpan terpisah. */
    public function errorReport(ImportBatch $batch): Spreadsheet
    {
        $headers = self::importer($batch->modul)->headers();

        $rows = (function () use ($batch) {
            foreach ($this->lines($batch) as $line) {
                if ($line['status'] === 'error') {
                    yield [...array_values($line['raw']), implode('; ', array_map(
                        fn ($e) => "{$e['kolom']}: {$e['alasan']}", $line['errors'],
                    ))];
                }
            }
        })();

        return TabularExcel::build([...$headers, 'Alasan'], $rows);
    }

    /**
     * Batch siap yang tak dikonfirmasi melewati masa simpan: berkas dihapus, status kedaluwarsa.
     * Berkas batch selesai/gagal yang lewat masa simpan ikut dibersihkan; `path` dikosongkan sebagai penanda sudah dibersihkan.
     * Klaim status dilakukan atomik sebelum berkas dihapus agar batch yang baru dikonfirmasi tidak kehilangan berkasnya.
     */
    public function prune(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDays(config('import.expire_days'));
        $expired = 0;

        foreach (ImportBatch::where('status', ImportBatch::SIAP)->where('created_at', '<', $cutoff)->get() as $batch) {
            $claimed = ImportBatch::whereKey($batch->id)->where('status', ImportBatch::SIAP)
                ->update(['status' => ImportBatch::KEDALUWARSA, 'path_hasil' => null]);

            if ($claimed === 1) {
                $disk->delete(array_filter([$batch->path, $batch->path_hasil]));
                $expired++;
            }
        }

        $finished = ImportBatch::whereIn('status', [ImportBatch::SELESAI, ImportBatch::GAGAL])
            ->where('created_at', '<', $cutoff)->where('path', '!=', '')->get();

        foreach ($finished as $batch) {
            $disk->delete(array_filter([
                $batch->path,
                $batch->path_hasil,
                "imports/{$batch->id}-hasil.jsonl",
                "imports/{$batch->id}-hasil.jsonl.tmp",
            ]));
            $batch->update(['path' => '', 'path_hasil' => null]);
        }

        return $expired;
    }

    /** @return Generator<int, array<string, mixed>> */
    private function lines(ImportBatch $batch): Generator
    {
        if ($batch->path_hasil === null || ! Storage::disk('local')->exists($batch->path_hasil)) {
            return;
        }

        $handle = fopen(Storage::disk('local')->path($batch->path_hasil), 'r');

        if ($handle === false) {
            return;
        }

        try {
            while (($line = fgets($handle)) !== false) {
                $decoded = json_decode($line, true);

                if (is_array($decoded)) {
                    yield $decoded;
                }
            }
        } finally {
            fclose($handle);
        }
    }
}
