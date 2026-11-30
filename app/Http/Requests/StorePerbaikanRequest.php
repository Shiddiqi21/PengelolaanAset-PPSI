<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePerbaikanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasRole('pemohon');
    }

    /**
     * Persiapkan data sebelum validasi untuk kompatibilitas ke belakang.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('items') && $this->filled('id_aset')) {
            $this->merge([
                'items' => [
                    [
                        'id_aset' => $this->input('id_aset'),
                        'tingkat_kerusakan' => $this->input('tingkat_kerusakan', 'kurang_baik'),
                        'deskripsi_kerusakan' => $this->input('deskripsi_kerusakan'),
                        'lokasi_fisik' => $this->input('lokasi_fisik'),
                        'foto_kerusakan' => $this->file('foto_kerusakan'),
                    ],
                ],
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'keterangan' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_aset' => ['required', 'integer', 'distinct', 'exists:aset,id_aset'],
            'items.*.tingkat_kerusakan' => ['nullable', 'string', 'in:kurang_baik,rusak_berat'],
            'items.*.deskripsi_kerusakan' => ['required', 'string', 'max:1500'],
            'items.*.lokasi_fisik' => ['nullable', 'string', 'max:255'],
            'items.*.foto_kerusakan' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Daftar barang yang diajukan perbaikan wajib diisi.',
            'items.array' => 'Format daftar barang tidak valid.',
            'items.min' => 'Minimal sertakan 1 barang yang diajukan perbaikannya.',
            'items.*.id_aset.required' => 'Pilih aset yang mengalami kerusakan.',
            'items.*.id_aset.integer' => 'Pilihan aset tidak valid.',
            'items.*.id_aset.distinct' => 'Aset yang sama tidak boleh dipilih lebih dari satu kali dalam satu pengajuan.',
            'items.*.id_aset.exists' => 'Aset yang dipilih tidak ditemukan dalam sistem.',
            'items.*.tingkat_kerusakan.in' => 'Tingkat kerusakan yang dipilih tidak valid.',
            'items.*.deskripsi_kerusakan.required' => 'Deskripsi kerusakan barang wajib diisi.',
            'items.*.deskripsi_kerusakan.max' => 'Deskripsi kerusakan maksimal 1500 karakter.',
            'items.*.lokasi_fisik.max' => 'Lokasi fisik aset maksimal 255 karakter.',
            'items.*.foto_kerusakan.file' => 'Berkas bukti kerusakan tidak valid.',
            'items.*.foto_kerusakan.image' => 'Berkas bukti kerusakan harus berupa gambar.',
            'items.*.foto_kerusakan.mimes' => 'Format foto harus berupa JPG, JPEG, PNG, atau WEBP.',
            'items.*.foto_kerusakan.max' => 'Ukuran foto maksimal 2 MB.',
            'keterangan.max' => 'Catatan tambahan maksimal 500 karakter.',
        ];
    }
}
