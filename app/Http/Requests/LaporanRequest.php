<?php

namespace App\Http\Requests;

use App\Enums\ReportType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Node A2 (jenis) + A3 (periode) diagram Pelaporan. */
class LaporanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'jenis' => ['required', Rule::enum(ReportType::class)],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if (Carbon::parse($this->input('mulai'))->diffInDays(Carbon::parse($this->input('selesai'))) > 366) {
                $v->errors()->add('selesai', 'Periode laporan maksimal 1 tahun.');
            }
        });
    }

    public function jenis(): ReportType
    {
        return ReportType::from($this->input('jenis'));
    }
}
