<?php

namespace App\Http\Requests;

use App\Models\ItemPenghapusan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProsesPenghapusanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('operator') ?? false;
    }

    public function rules(): array
    {
        $tindakLanjut = $this->input('tindak_lanjut_fakultas');
        $jalur = $this->input('jalur_penghapusan');

        $modeBaru = ! empty($tindakLanjut);
        $isDihapus = ! $modeBaru || $tindakLanjut === ItemPenghapusan::TINDAK_LANJUT_DIHAPUS;
        $isSharingAtauHibah = $isDihapus && in_array($jalur, ['sharing_internal', 'hibah_luar', 'hibah'], true);

        // Khusus mode legacy (tanpa tindak_lanjut_fakultas) dan jalur penjualan_lelang, pertahankan validasi penaksiran lama.
        // Khusus status tindak_lanjut_fakultas = 'dilelang' (Tahap 3), tidak perlu alur penaksiran Rektorat — cukup harga_lelang (nullable).
        $wajibPenaksiranLegacy = ! $modeBaru && in_array($jalur, ['penjualan_lelang', 'penjualan'], true);

        return [
            'tindak_lanjut_fakultas' => [
                'nullable',
                'string',
                Rule::in(array_keys(ItemPenghapusan::DAFTAR_TINDAK_LANJUT)),
            ],
            'jalur_penghapusan' => [
                $isDihapus ? 'required' : 'nullable',
                'string',
                'in:sharing_internal,hibah_luar,penjualan_lelang,penjualan,hibah,pemusnahan,diperbaiki,disimpan_gudang,dilelang,lainnya',
            ],
            'tanggal_penghapusan' => ['required', 'date'],
            'nomor_persetujuan_rektor' => ['nullable', 'string', 'max:150'],
            'pihak_penerima' => [
                $isSharingAtauHibah ? 'required' : 'nullable',
                'string',
                'max:150',
            ],
            'catatan_tim_peneliti' => [
                $wajibPenaksiranLegacy ? 'required' : 'nullable',
                'string',
                'max:2000',
            ],
            'catatan_tim_penilai' => [
                $wajibPenaksiranLegacy ? 'required' : 'nullable',
                'string',
                'max:2000',
            ],
            'nilai_taksiran' => [
                $wajibPenaksiranLegacy ? 'required' : 'nullable',
                'numeric',
                'min:0',
            ],
            'harga_lelang' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'catatan_tindak_lanjut' => ['nullable', 'string', 'max:1000'],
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
            'tindak_lanjut_fakultas.in' => 'Tindak lanjut fakultas harus salah satu dari: Dihapus, Diperbaiki, Disimpan di Gudang, atau Dilelang.',
            'jalur_penghapusan.required' => 'Jalur penghapusan aset wajib dipilih.',
            'jalur_penghapusan.in' => 'Jalur penghapusan tidak valid.',
            'tanggal_penghapusan.required' => 'Tanggal pelaksanaan tindak lanjut wajib diisi.',
            'tanggal_penghapusan.date' => 'Format tanggal pelaksanaan tidak valid.',
            'pihak_penerima.required' => 'Unit atau instansi pihak penerima wajib diisi untuk jalur sharing/hibah.',
            'pihak_penerima.max' => 'Nama pihak penerima maksimal 150 karakter.',
            'catatan_tim_peneliti.required' => 'Catatan hasil kajian Tim Peneliti wajib diisi untuk jalur penjualan/lelang.',
            'catatan_tim_penilai.required' => 'Catatan rekomendasi Tim Penilai Rektorat wajib diisi untuk jalur penjualan/lelang.',
            'nilai_taksiran.required' => 'Nilai taksiran atau estimasi hasil lelang wajib diisi berupa angka nominal.',
            'nilai_taksiran.numeric' => 'Nilai taksiran harus berupa angka yang valid.',
            'nilai_taksiran.min' => 'Nilai taksiran minimal Rp 0.',
            'harga_lelang.numeric' => 'Harga lelang harus berupa angka yang valid.',
            'harga_lelang.min' => 'Harga lelang minimal Rp 0.',
            'dokumen_sk.file' => 'Berkas surat keputusan harus berupa file yang valid.',
            'dokumen_sk.mimes' => 'Format berkas surat keputusan harus PDF, Word, atau Gambar.',
            'dokumen_sk.max' => 'Ukuran berkas surat keputusan maksimal 10 MB.',
        ];
    }
}
