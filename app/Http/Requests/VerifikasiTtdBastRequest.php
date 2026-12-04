<?php

namespace App\Http\Requests;

use App\Models\BeritaAcara;
use App\Support\PeranNama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifikasiTtdBastRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasAnyRole(PeranNama::OPERATOR, PeranNama::KASI_ASET, 'admin');
    }

    public function rules(): array
    {
        return [
            'keputusan' => [
                'required',
                'string',
                Rule::in([
                    BeritaAcara::TTD_TERVERIFIKASI,
                    BeritaAcara::TTD_PERLU_UNGGAH_ULANG,
                ]),
            ],
            'catatan_verifikasi_ttd' => [
                'nullable',
                'required_if:keputusan,' . BeritaAcara::TTD_PERLU_UNGGAH_ULANG,
                'string',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'keputusan.required' => 'Pilih keputusan verifikasi tanda tangan.',
            'keputusan.in' => 'Keputusan verifikasi harus berupa Terverifikasi atau Perlu Unggah Ulang.',
            'catatan_verifikasi_ttd.required_if' => 'Tuliskan alasan apabila scan BAST perlu diunggah ulang.',
        ];
    }
}
