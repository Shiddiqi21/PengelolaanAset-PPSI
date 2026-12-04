<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProsesPenghapusanRequest extends FormRequest
{
    /**
     * Operator Aset Fakultas dan Kasi Aset dapat memproses tindak lanjut pengembalian/penghapusan aset.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole('operator', 'kasi-aset') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('harga_lelang') && ! $this->filled('nilai_taksiran')) {
            $this->merge(['nilai_taksiran' => $this->input('harga_lelang')]);
        }
    }

    /**
     * Aturan validasi eksekusi tindak lanjut pengembalian / penghapusan aset oleh Fakultas:
     * 1. dihapus
     * 2. diperbaiki
     * 3. disimpan_gudang
     * 4. dilelang (cukup status barang dilelang & pencatatan harga lelang)
     * (+ jalur legacy untuk kompatibilitas mundur)
     */
    public function rules(): array
    {
        $jalur = $this->input('jalur_penghapusan');
        $isSharingAtauHibah = in_array($jalur, ['sharing_internal', 'hibah_luar', 'hibah'], true);
        $isLegacyPenjualan = in_array($jalur, ['penjualan_lelang', 'penjualan'], true);
        $isDilelang = $jalur === 'dilelang';

        return [
            'jalur_penghapusan' => [
                'required',
                'string',
                'in:dihapus,diperbaiki,disimpan_gudang,dilelang,sharing_internal,hibah_luar,penjualan_lelang,penjualan,hibah,pemusnahan,lainnya',
            ],
            'tanggal_penghapusan' => ['required', 'date'],
            'nomor_persetujuan_rektor' => ['nullable', 'string', 'max:150'],
            'id_ruangan_gudang' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
            'catatan_tindak_lanjut' => ['nullable', 'string', 'max:2000'],
            'pihak_penerima' => [
                $isSharingAtauHibah ? 'required' : 'nullable',
                'string',
                'max:150',
            ],
            'catatan_tim_peneliti' => [
                $isLegacyPenjualan ? 'required' : 'nullable',
                'string',
                'max:2000',
            ],
            'catatan_tim_penilai' => [
                $isLegacyPenjualan ? 'required' : 'nullable',
                'string',
                'max:2000',
            ],
            'harga_lelang' => ['nullable', 'numeric', 'min:0'],
            'nilai_taksiran' => [
                ($isDilelang || $isLegacyPenjualan) ? 'required' : 'nullable',
                'numeric',
                'min:0',
            ],
            'dokumen_sk' => [
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png,doc,docx',
                'max:10240',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'jalur_penghapusan.required' => 'Tindak lanjut Fakultas wajib dipilih.',
            'jalur_penghapusan.in' => 'Tindak lanjut yang dipilih tidak valid.',
            'tanggal_penghapusan.required' => 'Tanggal pelaksanaan tindak lanjut wajib diisi.',
            'tanggal_penghapusan.date' => 'Format tanggal pelaksanaan tidak valid.',
            'pihak_penerima.required' => 'Unit atau instansi pihak penerima wajib diisi untuk jalur sharing/hibah.',
            'pihak_penerima.max' => 'Nama pihak penerima maksimal 150 karakter.',
            'catatan_tim_peneliti.required' => 'Catatan hasil kajian Tim Peneliti wajib diisi.',
            'catatan_tim_penilai.required' => 'Catatan rekomendasi Tim Penilai wajib diisi.',
            'nilai_taksiran.required' => 'Harga lelang wajib dicatat untuk tindak lanjut Dilelang.',
            'nilai_taksiran.numeric' => 'Harga lelang harus berupa angka nominal yang valid.',
            'nilai_taksiran.min' => 'Harga lelang minimal Rp 0.',
            'dokumen_sk.file' => 'Berkas lampiran harus berupa file yang valid.',
            'dokumen_sk.mimes' => 'Format berkas lampiran harus PDF, Word, atau Gambar.',
            'dokumen_sk.max' => 'Ukuran berkas lampiran maksimal 10 MB.',
        ];
    }
}
