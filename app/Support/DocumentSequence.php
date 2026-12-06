<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Generator nomor urut atomik berbasis tabel `document_sequences` (aman pada range kosong & angka > 9999). */
final class DocumentSequence
{
    public static function next(string $key, int $existingMax = 0): int
    {
        return self::reserve($key, 1, $existingMax);
    }

    /**
     * Memesan rentang nomor urut berurutan sebanyak `$count` secara atomik dan mengembalikan nomor awal.
     */
    public static function reserve(string $key, int $count, int $existingMax = 0): int
    {
        if ($count < 1) {
            throw new InvalidArgumentException('Jumlah nomor urut yang dipesan minimal 1.');
        }

        return DB::transaction(function () use ($key, $count, $existingMax): int {
            $now = now();

            DB::table('document_sequences')->insertOrIgnore([
                'key' => $key,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = DB::table('document_sequences')
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            $start = max((int) ($row?->last_number ?? 0), $existingMax) + 1;
            $end = $start + $count - 1;

            DB::table('document_sequences')
                ->where('key', $key)
                ->update([
                    'last_number' => $end,
                    'updated_at' => $now,
                ]);

            return $start;
        });
    }
}
