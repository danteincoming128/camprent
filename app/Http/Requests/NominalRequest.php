<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Input nominal tunai (pembayaran, pelunasan, biaya tambahan, koreksi). */
class NominalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Terima "150.000" atau "Rp 150.000".
        $this->merge(['nominal' => preg_replace('/\D/', '', (string) $this->input('nominal'))]);
    }

    public function rules(): array
    {
        return [
            'nominal' => ['required', 'integer', 'min:0', 'max:100000000'],
            'catatan' => ['nullable', 'string', 'max:300'],
        ];
    }
}
