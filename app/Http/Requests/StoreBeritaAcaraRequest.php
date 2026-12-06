<?php

namespace App\Http\Requests;

use App\Enums\Kondisi;
use App\Models\AssetCategory;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBeritaAcaraRequest extends FormRequest
{
    public const MAX_ITEMS = 100;

    public const MAX_UNITS_PER_ITEM = 500;

    public const MAX_TOTAL_UNITS = 1000;

    public const MAX_DOKUMEN = 10;

    public function authorize(): bool
    {
        return $this->user()->can('create', BeritaAcaraPenerimaan::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'unit_id' => $this->unitIdRule($this->user()?->unit_id === null),
            'no_berita_acara' => ['required', 'string', 'max:90', Rule::unique('berita_acara_penerimaans', 'no_berita_acara')],
            'tanggal_penerimaan' => ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'sumber_perolehan' => ['nullable', 'string', 'max:255'],
            'no_kontrak_spk' => ['required', 'string', 'max:100'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['draft', 'submitted'])],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.nama_aset' => ['required', 'string', 'max:255'],
            'items.*.merk_type' => ['nullable', 'string', 'max:255'],
            'items.*.category_id' => [
                'required', 'integer',
                Rule::exists('asset_categories', 'id')->whereNotNull('parent_id'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    // Fail fast at submit time — Task 5's PenerimaanAsetEffect re-checks this
                    // again at final approval as a race-condition guard (the code could be
                    // cleared between submit and approve).
                    if ($this->input('status') !== 'submitted') {
                        return;
                    }

                    $category = AssetCategory::find($value);

                    if ($category && blank($category->code)) {
                        $fail("Kategori \"{$category->name}\" belum punya kode BMD. Isi dulu lewat halaman Kategori Aset.");
                    }
                },
            ],
            'items.*.jumlah_unit' => ['required', 'integer', 'min:1', 'max:'.self::MAX_UNITS_PER_ITEM],
            'items.*.nilai_per_unit' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'items.*.kondisi_awal' => ['required', Rule::in([Kondisi::Baik->value, Kondisi::RusakRingan->value, Kondisi::RusakBerat->value])],
            'dokumen' => ['nullable', 'array', 'max:'.self::MAX_DOKUMEN],
            'dokumen.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = $this->input('items', []);
            if (! is_array($items)) {
                return;
            }

            $totalUnits = 0;
            foreach ($items as $item) {
                $totalUnits += (int) ($item['jumlah_unit'] ?? 0);
            }

            if ($totalUnits > self::MAX_TOTAL_UNITS) {
                $validator->errors()->add('items', 'Total seluruh unit dalam satu Berita Acara maksimal '.self::MAX_TOTAL_UNITS.' unit.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'unit_id.required' => 'Unit kerja penerima wajib dipilih.',
            'no_berita_acara.unique' => 'Nomor Berita Acara ini sudah dipakai.',
            'no_berita_acara.max' => 'Nomor Berita Acara maksimal 90 karakter.',
            'tanggal_penerimaan.after_or_equal' => 'Tanggal penerimaan tidak valid (sebelum tahun 1900).',
            'tanggal_penerimaan.before_or_equal' => 'Tanggal penerimaan tidak boleh di masa depan.',
            'items.required' => 'Tambahkan minimal satu barang yang diterima.',
            'items.max' => 'Maksimal '.self::MAX_ITEMS.' jenis barang per Berita Acara.',
            'items.*.jumlah_unit.max' => 'Jumlah unit per baris maksimal '.self::MAX_UNITS_PER_ITEM.' unit.',
            'items.*.nilai_per_unit.max' => 'Nilai per unit melebihi batas maksimum sistem.',
            'items.*.kondisi_awal.in' => 'Kondisi awal aset diterima tidak boleh berstatus hilang.',
            'dokumen.max' => 'Maksimal '.self::MAX_DOKUMEN.' berkas dokumen pendukung.',
        ];
    }

    /** @return list<mixed> */
    protected function unitIdRule(bool $required): array
    {
        return [
            $required ? 'required' : 'nullable',
            'integer',
            Rule::exists('units', 'id'),
            function (string $attribute, mixed $value, \Closure $fail) {
                if ($value === null || $value === '') {
                    return;
                }

                $unit = Unit::find($value);

                if ($unit !== null && ! $this->user()->canAccessUnit($unit)) {
                    $fail('Anda tidak memiliki akses untuk unit kerja tersebut.');
                }
            },
        ];
    }
}
