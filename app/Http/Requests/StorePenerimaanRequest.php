<?php

namespace App\Http\Requests;

use App\Models\ItemPengadaan;
use App\Models\ItemPenerimaan;
use App\Models\Pengajuan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePenerimaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasAnyRole('operator', 'kasi-aset');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('jenis_penerimaan')) {
            $this->merge(['jenis_penerimaan' => 'pengadaan']);
        }
    }

    public function rules(): array
    {
        $isHibah = $this->input('jenis_penerimaan') === 'hibah';

        $baseRules = [
            'jenis_penerimaan' => ['required', 'string', 'in:pengadaan,hibah'],
            'metode_perolehan' => ['required', 'string', 'max:150'],
            'id_vendor' => [
                $isHibah ? 'nullable' : 'required_without:pemberi_barang',
                'nullable',
                'integer',
                'exists:vendor,id_vendor',
            ],
            'pemberi_barang' => [
                'required_without:id_vendor',
                'nullable',
                'string',
                'max:200',
            ],
            'tanggal_terima' => ['required', 'date'],
            'nomor_nota' => ['required', 'string', 'max:50'],
            'bukti_nota' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'catatan' => ['nullable', 'string'],
            'registrasi_aset' => ['nullable', 'boolean'],
            'id_ruangan' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
            'id_pengguna_pj' => ['nullable', 'integer', 'exists:pengguna,id_pengguna'],
            'items' => ['required', 'array', 'min:1'],
        ];

        if ($isHibah) {
            return array_merge($baseRules, [
                'id_pengajuan' => ['nullable'],
                'items.*.id_kategori' => ['required', 'integer', 'exists:kategori_aset,id_kategori'],
                'items.*.nama_barang' => ['required', 'string', 'max:150'],
                'items.*.merek_tipe' => ['nullable', 'string', 'max:100'],
                'items.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
                'items.*.jumlah_diterima' => ['required', 'integer', 'min:1'],
                'items.*.spesifikasi_diterima' => ['nullable', 'string'],
                'items.*.hasil_verifikasi' => ['nullable', 'string', 'in:sesuai,kurang,tidak_sesuai'],
                'items.*.catatan_kekurangan' => ['nullable', 'string'],
            ]);
        }

        return array_merge($baseRules, [
            'id_pengajuan' => ['required', 'integer', 'exists:pengajuan,id_pengajuan'],
            'items.*.id_item_pengadaan' => ['required', 'integer', 'exists:item_pengadaan,id_item_pengadaan'],
            'items.*.jumlah_diterima' => ['required', 'integer', 'min:0'],
            'items.*.spesifikasi_diterima' => ['nullable', 'string'],
            'items.*.hasil_verifikasi' => ['required', 'string', 'in:sesuai,kurang,tidak_sesuai'],
            'items.*.catatan_kekurangan' => ['nullable', 'string'],
        ]);
    }

    public function messages(): array
    {
        return [
            'metode_perolehan.required' => 'Metode perolehan barang wajib diketik manual oleh operator.',
            'metode_perolehan.max' => 'Metode perolehan barang maksimal 150 karakter.',
            'id_pengajuan.required' => 'Pengajuan pengadaan wajib dipilih.',
            'id_pengajuan.exists' => 'Pengajuan yang dipilih tidak valid.',
            'id_vendor.required_without' => 'Pilih vendor pemasok atau ketik nama pihak pemberi barang secara manual.',
            'id_vendor.exists' => 'Vendor pemasok yang dipilih tidak ditemukan.',
            'pemberi_barang.required_without' => 'Nama pihak pemberi barang / pemberi hibah wajib diketik jika tanpa vendor.',
            'tanggal_terima.required' => 'Tanggal terima barang wajib diisi.',
            'tanggal_terima.date' => 'Format tanggal terima barang tidak valid.',
            'nomor_nota.required' => 'Nomor nota / surat serah terima wajib diisi.',
            'nomor_nota.max' => 'Nomor nota maksimal 50 karakter.',
            'bukti_nota.file' => 'Bukti nota / surat jalan harus berupa berkas yang valid.',
            'bukti_nota.mimes' => 'Format bukti nota / surat jalan harus berupa PDF, JPG, atau PNG.',
            'bukti_nota.max' => 'Ukuran berkas bukti nota / surat jalan maksimal 5 MB.',
            'items.required' => 'Daftar item barang tidak boleh kosong.',
            'items.min' => 'Minimal satu item barang harus dicatat.',
            'items.*.id_kategori.required' => 'Kategori aset untuk barang hibah wajib dipilih.',
            'items.*.nama_barang.required' => 'Nama barang hibah wajib diisi.',
            'items.*.jumlah_diterima.required' => 'Jumlah diterima wajib diisi.',
            'items.*.jumlah_diterima.integer' => 'Jumlah diterima harus berupa angka bulat.',
            'items.*.jumlah_diterima.min' => 'Jumlah diterima tidak valid.',
            'items.*.hasil_verifikasi.required' => 'Hasil verifikasi item wajib ditentukan.',
            'items.*.hasil_verifikasi.in' => 'Hasil verifikasi harus bernilai sesuai, kurang, atau tidak sesuai.',
            'id_ruangan.exists' => 'Ruangan penempatan yang dipilih tidak valid.',
            'id_pengguna_pj.exists' => 'Penanggung jawab yang dipilih tidak valid.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('jenis_penerimaan') === 'hibah') {
                return;
            }

            if ($this->filled('id_pengajuan')) {
                $pengajuan = Pengajuan::find($this->id_pengajuan);
                if (! $pengajuan || $pengajuan->jenis_pengajuan !== 'pengadaan') {
                    $validator->errors()->add('id_pengajuan', 'Pengajuan harus berupa pengajuan pengadaan aset.');
                } elseif (! in_array($pengajuan->status, ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], true)) {
                    $validator->errors()->add('id_pengajuan', 'Pengajuan belum didisposisikan ke Operator atau tidak sedang dalam proses penerimaan.');
                }
            }

            $items = $this->input('items', []);
            if (is_array($items)) {
                $adaItemDiproses = false;

                foreach ($items as $index => $item) {
                    $hasil = $item['hasil_verifikasi'] ?? '';
                    $catatan = trim($item['catatan_kekurangan'] ?? '');
                    $jumlahDiterima = isset($item['jumlah_diterima']) ? (int) $item['jumlah_diterima'] : 0;
                    $idItemPengadaan = $item['id_item_pengadaan'] ?? null;

                    if ($jumlahDiterima > 0 || $hasil !== 'sesuai') {
                        $adaItemDiproses = true;
                    }

                    $itemPengadaan = $idItemPengadaan ? ItemPengadaan::find($idItemPengadaan) : null;
                    if ($itemPengadaan) {
                        if (($itemPengadaan->status_persetujuan ?? 'disetujui') === 'ditolak' && ($jumlahDiterima > 0 || $hasil !== 'sesuai')) {
                            $validator->errors()->add("items.{$index}.id_item_pengadaan", "Barang \"{$itemPengadaan->nama_barang}\" tidak disetujui Fakultas sehingga tidak dapat diterima.");
                            continue;
                        }

                        if ($jumlahDiterima === 0 && $hasil === 'sesuai') {
                            // Item tidak dikirim pada nota/vendor ini (multi-vendor / bertahap)
                            continue;
                        }

                        if (in_array($hasil, ['kurang', 'tidak_sesuai'], true) && empty($catatan)) {
                            $validator->errors()->add("items.{$index}.catatan_kekurangan", 'Catatan kekurangan/ketidaksesuaian wajib diisi untuk hasil verifikasi kurang atau tidak sesuai.');
                        }
                    }
                }

                if (! $adaItemDiproses && count($items) > 0) {
                    $validator->errors()->add('items', 'Pilih minimal satu barang dengan jumlah diterima > 0 atau status verifikasi yang relevan pada nota vendor ini.');
                }
            }
        });
    }
}
