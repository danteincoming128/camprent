<?php

namespace App\Http\Requests;

use App\Services\PricingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Decision D1 diagram Pemesanan: "Data lengkap dan tanggal valid?"
 * Gagal validasi = cabang [Tidak Lengkap / Tidak Valid] -> A4 minta perbaiki data.
 */
class BookingRequest extends FormRequest
{
    public const MAKS_HARI = 30;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = collect($this->input('items', []))
            ->filter(fn ($i) => is_array($i) && (int) ($i['jumlah'] ?? 0) > 0)
            ->values()
            ->all();

        $this->merge([
            'items' => $items,
            'nama_pelanggan' => trim((string) $this->input('nama_pelanggan')),
            'no_hp' => trim((string) $this->input('no_hp')),
        ]);
    }

    public function rules(): array
    {
        return [
            'nama_pelanggan' => ['required', 'string', 'min:3', 'max:100'],
            'no_hp' => ['required', 'string', 'regex:/^[0-9+\-\s]{8,20}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'tanggal_ambil' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'tanggal_kembali' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal_ambil'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.equipment_id' => ['required', 'integer', Rule::exists('equipments', 'id')->where('aktif', true)],
            'items.*.jumlah' => ['required', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->hasAny(['tanggal_ambil', 'tanggal_kembali'])) {
                return;
            }
            $lama = app(PricingService::class)->lamaSewa($this->input('tanggal_ambil'), $this->input('tanggal_kembali'));
            if ($lama > self::MAKS_HARI) {
                $v->errors()->add('tanggal_kembali', 'Lama sewa maksimal '.self::MAKS_HARI.' hari.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'no_hp.regex' => 'Nomor HP hanya boleh berisi angka (8–20 digit).',
            'items.required' => 'Pilih minimal satu peralatan.',
            'items.min' => 'Pilih minimal satu peralatan.',
            'tanggal_ambil.after_or_equal' => 'Tanggal ambil tidak boleh sebelum hari ini.',
            'tanggal_kembali.after_or_equal' => 'Tanggal kembali tidak boleh sebelum tanggal ambil.',
        ];
    }
}
