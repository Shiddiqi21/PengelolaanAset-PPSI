<?php

namespace App\Http\Requests;

use App\Models\ItemPenerimaan;
use App\Models\ItemPengadaan;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Services\DisposisiPengajuanService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePenerimaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasRole('operator');
    }

    protected function prepareForValidation(): void
    {
        // Pertahankan kompatibilitas request legacy (yang mengirim id_pengajuan tanpa key metode_perolehan)
        if (! $this->exists('metode_perolehan') && $this->filled('id_pengajuan')) {
            $this->merge([
                'metode_perolehan' => PenerimaanAset::METODE_KUITANSI,
            ]);
        }

        if ($this->input('id_pengajuan') === '') {
            $this->merge(['id_pengajuan' => null]);
        }
        if ($this->input('id_vendor') === '') {
            $this->merge(['id_vendor' => null]);
        }
    }

    public function rules(): array
    {
        $isHibah = $this->input('metode_perolehan') === PenerimaanAset::METODE_HIBAH;
        $pakaiPengajuan = ! $isHibah || $this->filled('id_pengajuan');

        return [
            'metode_perolehan' => [
                'required',
                'string',
                Rule::in(array_keys(PenerimaanAset::DAFTAR_METODE_PEROLEHAN)),
            ],
            'id_pengajuan' => [
                $isHibah ? 'nullable' : 'required',
                'integer',
                'exists:pengajuan,id_pengajuan',
            ],
            'id_vendor' => [
                $isHibah ? 'nullable' : 'required',
                'integer',
                'exists:vendor,id_vendor',
            ],
            'asal_hibah' => [
                $isHibah ? 'required' : 'nullable',
                'string',
                'max:150',
            ],
            'tanggal_terima' => ['required', 'date'],
            'nomor_nota' => ['required', 'string', 'max:50'],
            'catatan' => ['nullable', 'string'],
            'dokumen_bukti' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'registrasi_aset' => ['nullable', 'boolean'],
            'id_ruangan' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
            'id_pengguna_pj' => ['nullable', 'integer', 'exists:pengguna,id_pengguna'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_item_pengadaan' => [
                $pakaiPengajuan ? 'required' : 'nullable',
                'integer',
                'exists:item_pengadaan,id_item_pengadaan',
            ],
            'items.*.id_kategori' => [
                $pakaiPengajuan ? 'nullable' : 'required',
                'integer',
                'exists:kategori_aset,id_kategori',
            ],
            'items.*.nama_barang' => [
                $pakaiPengajuan ? 'nullable' : 'required',
                'string',
                'max:150',
            ],
            'items.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'items.*.jumlah_diterima' => ['required', 'integer', $pakaiPengajuan ? 'min:0' : 'min:1'],
            'items.*.spesifikasi_diterima' => ['nullable', 'string'],
            'items.*.hasil_verifikasi' => [
                $isHibah ? 'nullable' : 'required',
                'string',
                'in:sesuai,kurang,tidak_sesuai',
            ],
            'items.*.catatan_kekurangan' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'metode_perolehan.required' => 'Metode perolehan barang wajib dipilih.',
            'metode_perolehan.in' => 'Metode perolehan harus salah satu dari: Kontrak, e-Katalog, Kuitansi / Beli Langsung, atau Hibah.',
            'id_pengajuan.required' => 'Pengajuan pengadaan wajib dipilih untuk metode pembelian.',
            'id_pengajuan.exists' => 'Pengajuan yang dipilih tidak valid.',
            'id_vendor.required' => 'Vendor pemasok wajib dipilih untuk metode pembelian.',
            'id_vendor.exists' => 'Vendor pemasok yang dipilih tidak ditemukan.',
            'asal_hibah.required' => 'Asal / pemberi hibah wajib diisi untuk penerimaan jalur Hibah.',
            'asal_hibah.max' => 'Asal / pemberi hibah maksimal 150 karakter.',
            'tanggal_terima.required' => 'Tanggal terima barang wajib diisi.',
            'tanggal_terima.date' => 'Format tanggal terima barang tidak valid.',
            'nomor_nota.required' => 'Nomor nota / surat jalan / surat hibah wajib diisi.',
            'nomor_nota.max' => 'Nomor nota maksimal 50 karakter.',
            'dokumen_bukti.mimes' => 'Berkas nota/faktur/surat hibah harus berformat PDF, JPG, JPEG, atau PNG.',
            'dokumen_bukti.max' => 'Ukuran berkas nota/faktur/surat hibah maksimal 10 MB.',
            'items.required' => 'Daftar item barang tidak boleh kosong.',
            'items.min' => 'Minimal satu item barang harus dicatat.',
            'items.*.id_kategori.required' => 'Kategori aset wajib dipilih untuk setiap barang hibah.',
            'items.*.nama_barang.required' => 'Nama barang wajib diisi untuk setiap barang hibah.',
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
            $isHibah = $this->input('metode_perolehan') === PenerimaanAset::METODE_HIBAH;

            if ($this->filled('id_pengajuan')) {
                $pengajuan = Pengajuan::find($this->id_pengajuan);
                if (! $pengajuan || $pengajuan->jenis_pengajuan !== 'pengadaan') {
                    $validator->errors()->add('id_pengajuan', 'Pengajuan harus berupa pengajuan pengadaan aset.');
                } elseif (! in_array($pengajuan->status, array_merge(DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI, ['diproses']), true)) {
                    $validator->errors()->add('id_pengajuan', 'Pengajuan belum didisposisikan oleh Kasi Aset & Keuangan atau tidak sedang dalam proses penerimaan.');
                }
            }

            if ($isHibah) {
                return;
            }

            $items = $this->input('items', []);
            if (is_array($items)) {
                foreach ($items as $index => $item) {
                    $hasil = $item['hasil_verifikasi'] ?? '';
                    $catatan = trim((string) ($item['catatan_kekurangan'] ?? ''));
                    $jumlahDiterima = isset($item['jumlah_diterima']) ? (int) $item['jumlah_diterima'] : 0;
                    $idItemPengadaan = $item['id_item_pengadaan'] ?? null;

                    $itemPengadaan = $idItemPengadaan ? ItemPengadaan::find($idItemPengadaan) : null;
                    if ($itemPengadaan) {
                        $diterimaSebelumnya = ItemPenerimaan::where('id_item_pengadaan', $itemPengadaan->id_item_pengadaan)
                            ->where('hasil_verifikasi', 'sesuai')
                            ->sum('jumlah_diterima');
                        $sisaDiminta = max(0, $itemPengadaan->jumlah - $diterimaSebelumnya);

                        if (in_array($hasil, ['kurang', 'tidak_sesuai'], true) && empty($catatan)) {
                            $validator->errors()->add("items.{$index}.catatan_kekurangan", 'Catatan kekurangan/ketidaksesuaian wajib diisi untuk hasil verifikasi kurang atau tidak sesuai.');
                        } elseif ($jumlahDiterima < $sisaDiminta && empty($catatan)) {
                            $validator->errors()->add("items.{$index}.catatan_kekurangan", "Catatan kekurangan wajib diisi karena jumlah diterima ({$jumlahDiterima}) kurang dari sisa kebutuhan ({$sisaDiminta}).");
                        }
                    }
                }
            }
        });
    }
}
