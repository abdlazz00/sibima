<?php

namespace App\Http\Requests;

use App\Enums\AssetReportStatus;
use App\Enums\Kondisi;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LaporanRusakHilangRequest extends FormRequest
{
    public const SORTABLE = [
        'nomor_laporan',
        'tanggal_kejadian',
        'nama_aset',
        'kondisi_baru',
        'nilai_perolehan',
        'nilai_buku',
        'status',
    ];

    private const FILTER_KEYS = ['dari', 'sampai', 'kondisi', 'status', 'unit_id', 'category_id'];

    public function authorize(): bool
    {
        return $this->user()?->can('laporan.rusak-hilang') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'kondisi' => ['nullable', Rule::in([Kondisi::RusakRingan->value, Kondisi::RusakBerat->value, Kondisi::Hilang->value])],
            'status' => ['nullable', Rule::enum(AssetReportStatus::class)],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'category_id' => ['nullable', 'integer', 'exists:asset_categories,id'],
            'urut' => ['nullable', Rule::in(self::SORTABLE)],
            'arah' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $unitId = $this->input('unit_id');

            if ($unitId === null || $unitId === '' || $validator->errors()->has('unit_id')) {
                return;
            }

            $unit = Unit::find($unitId);

            if ($unit === null || ! $this->user()->canAccessUnit($unit)) {
                $validator->errors()->add('unit_id', 'Unit di luar cakupan Anda.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return array_filter(
            $this->safe()->only(self::FILTER_KEYS),
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /** @return array{urut: string, arah: string} */
    public function sorting(): array
    {
        return [
            'urut' => $this->validated('urut') ?: 'tanggal_kejadian',
            'arah' => $this->validated('arah') ?: 'desc',
        ];
    }
}
