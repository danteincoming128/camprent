<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PengembalianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = collect($this->input('items', []))->map(function ($i) {
            if (is_array($i) && isset($i['biaya'])) {
                $angka = preg_replace('/\D/', '', (string) $i['biaya']);
                $i['biaya'] = $angka === '' ? null : $angka;
            }

            return $i;
        })->all();
        $this->merge([
            'items' => $items,
            'nominal_bayar' => $this->filled('nominal_bayar') ? preg_replace('/\D/', '', (string) $this->input('nominal_bayar')) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.kembali' => ['required', 'integer', 'min:0'],
            'items.*.rusak' => ['required', 'integer', 'min:0'],
            'items.*.biaya' => ['nullable', 'integer', 'min:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:200'],
            'konfirmasi_selisih' => ['nullable', 'boolean'],
            'catatan_selisih' => ['nullable', 'string', 'max:300'],
            'pembayaran' => ['nullable', 'in:TUNAI,QRIS,BELUM'],
            'nominal_bayar' => ['nullable', 'integer', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
