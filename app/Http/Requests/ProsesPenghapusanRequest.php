<?php

namespace App\Http\Requests;

use App\Models\Pengajuan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProsesPenghapusanRequest extends FormRequest
{
    public const JALUR_VALID = [
        'dihapus',
        'diperbaiki',
        'disimpan_gudang',
        'dilelang',
        'sharing_internal',
        'hibah_luar',
        'penjualan_lelang',
        'penjualan',
        'hibah',
        'pemusnahan',
        'lainnya',
    ];

    /**
     * Operator Aset Fakultas dan Kasi Aset dapat memproses tindak lanjut pengembalian/penghapusan aset.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole('operator', 'kasi-aset') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('items') && $this->filled('harga_lelang') && ! $this->filled('nilai_taksiran')) {
            $this->merge(['nilai_taksiran' => $this->input('harga_lelang')]);
        }
    }

    /**
     * Aturan validasi eksekusi tindak lanjut pengembalian / penghapusan aset oleh Fakultas:
     * Mendukung pemilihan tindak lanjut per-item melalui array `items`,
     * serta format legacy satu `jalur_penghapusan` untuk kompatibilitas mundur.
     */
    public function rules(): array
    {
        $jalurValid = implode(',', self::JALUR_VALID);

        $commonRules = [
            'tanggal_penghapusan' => ['required', 'date'],
            'nomor_persetujuan_rektor' => ['nullable', 'string', 'max:150'],
            'id_ruangan_gudang' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
            'catatan_tindak_lanjut' => ['nullable', 'string', 'max:2000'],
            'dokumen_sk' => [
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png,doc,docx',
                'max:10240',
            ],
        ];

        if ($this->has('items')) {
            return array_merge($commonRules, [
                'items' => ['required', 'array', 'min:1'],
                'items.*.id_item_penghapusan' => ['required', 'integer'],
                'items.*.jalur_penghapusan' => ['required', 'string', "in:{$jalurValid}"],
                'items.*.harga_lelang' => ['nullable', 'numeric', 'min:0'],
                'items.*.id_ruangan_gudang' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
                'items.*.pihak_penerima' => ['nullable', 'string', 'max:150'],
                'pihak_penerima' => ['nullable', 'string', 'max:150'],
                'catatan_tim_peneliti' => ['nullable', 'string', 'max:2000'],
                'catatan_tim_penilai' => ['nullable', 'string', 'max:2000'],
                'harga_lelang' => ['nullable', 'numeric', 'min:0'],
                'nilai_taksiran' => ['nullable', 'numeric', 'min:0'],
            ]);
        }

        $jalur = $this->input('jalur_penghapusan');
        $isSharingAtauHibah = in_array($jalur, ['sharing_internal', 'hibah_luar', 'hibah'], true);
        $isLegacyPenjualan = in_array($jalur, ['penjualan_lelang', 'penjualan'], true);
        $isDilelang = $jalur === 'dilelang';

        return array_merge($commonRules, [
            'jalur_penghapusan' => ['required', 'string', "in:{$jalurValid}"],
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
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var Pengajuan|null $pengajuan */
            $pengajuan = $this->route('pengajuan');
            if ($pengajuan && ! $pengajuan instanceof Pengajuan) {
                $pengajuan = Pengajuan::find($pengajuan);
            }
            $pengajuan?->loadMissing(['pemohon.unit', 'itemPenghapusan.aset.penempatanAktif.ruangan.unit']);

            $normalisasiUnit = static function (?string $nama): string {
                $teks = preg_replace('/\s+/u', ' ', trim((string) $nama)) ?? '';

                return mb_strtolower($teks, 'UTF-8');
            };

            if (! $this->has('items')) {
                if ($this->input('jalur_penghapusan') === 'sharing_internal' && $pengajuan) {
                    $penerimaNorm = $normalisasiUnit($this->input('pihak_penerima'));
                    if ($penerimaNorm !== '') {
                        foreach ($pengajuan->itemPenghapusan as $it) {
                            $namaUnitAsal = $it->aset?->penempatanAktif?->ruangan?->unit?->nama_unit
                                ?? $pengajuan->pemohon?->unit?->nama_unit;
                            if ($namaUnitAsal && $penerimaNorm === $normalisasiUnit($namaUnitAsal)) {
                                $validator->errors()->add(
                                    'pihak_penerima',
                                    "Unit penerima Sharing Internal tidak boleh sama dengan unit asal yang mengembalikan aset ({$namaUnitAsal})."
                                );
                                break;
                            }
                        }
                    }
                }

                return;
            }

            $items = $this->input('items');
            if (! is_array($items) || count($items) === 0) {
                return;
            }

            $itemsMap = $pengajuan
                ? $pengajuan->itemPenghapusan->keyBy(fn ($it) => (int) $it->id_item_penghapusan)
                : collect();
            $expectedIds = $itemsMap->keys()->all();

            $seenIds = [];

            foreach ($items as $idx => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $itemId = isset($row['id_item_penghapusan']) ? (int) $row['id_item_penghapusan'] : 0;
                $jalur = $row['jalur_penghapusan'] ?? null;

                if (! empty($expectedIds)) {
                    if (! in_array($itemId, $expectedIds, true)) {
                        $validator->errors()->add(
                            "items.{$idx}.id_item_penghapusan",
                            'Item aset tidak termasuk dalam pengajuan ini.'
                        );
                    } elseif (in_array($itemId, $seenIds, true)) {
                        $validator->errors()->add(
                            "items.{$idx}.id_item_penghapusan",
                            'Item aset duplikat pada daftar tindak lanjut.'
                        );
                    } else {
                        $seenIds[] = $itemId;
                    }
                }

                if ($jalur === 'dilelang') {
                    $hargaLelang = $row['harga_lelang'] ?? null;
                    if ($hargaLelang === null || $hargaLelang === '') {
                        $validator->errors()->add(
                            "items.{$idx}.harga_lelang",
                            'Harga lelang wajib diisi untuk aset yang dilelang.'
                        );
                    }
                }

                if (in_array($jalur, ['sharing_internal', 'hibah_luar', 'hibah'], true)) {
                    $penerima = $row['pihak_penerima'] ?? $this->input('pihak_penerima');
                    if ($penerima === null || trim((string) $penerima) === '') {
                        $validator->errors()->add(
                            "items.{$idx}.pihak_penerima",
                            'Unit atau instansi pihak penerima wajib diisi untuk jalur sharing/hibah.'
                        );
                    } elseif ($jalur === 'sharing_internal' && $pengajuan) {
                        $itemObj = $itemsMap->get($itemId);
                        $namaUnitAsal = $itemObj?->aset?->penempatanAktif?->ruangan?->unit?->nama_unit
                            ?? $pengajuan->pemohon?->unit?->nama_unit;
                        if ($namaUnitAsal && $normalisasiUnit((string) $penerima) === $normalisasiUnit($namaUnitAsal)) {
                            $validator->errors()->add(
                                "items.{$idx}.pihak_penerima",
                                "Unit penerima Sharing Internal tidak boleh sama dengan unit asal yang mengembalikan aset ({$namaUnitAsal})."
                            );
                        }
                    }
                }

                if (in_array($jalur, ['penjualan_lelang', 'penjualan'], true)) {
                    $hargaLelang = $row['harga_lelang'] ?? $this->input('nilai_taksiran');
                    if ($hargaLelang === null || $hargaLelang === '') {
                        $validator->errors()->add(
                            "items.{$idx}.harga_lelang",
                            'Harga lelang wajib diisi untuk jalur penjualan/lelang.'
                        );
                    }
                    if (! $this->filled('catatan_tim_peneliti')) {
                        $validator->errors()->add('catatan_tim_peneliti', 'Catatan hasil kajian Tim Peneliti wajib diisi.');
                    }
                    if (! $this->filled('catatan_tim_penilai')) {
                        $validator->errors()->add('catatan_tim_penilai', 'Catatan rekomendasi Tim Penilai wajib diisi.');
                    }
                }
            }

            if (! empty($expectedIds) && count($seenIds) < count($expectedIds)) {
                $validator->errors()->add(
                    'items',
                    'Seluruh aset di dalam pengajuan wajib ditentukan tindak lanjutnya.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Daftar tindak lanjut per aset wajib diisi.',
            'items.array' => 'Format daftar tindak lanjut per aset tidak valid.',
            'items.min' => 'Minimal satu aset wajib ditentukan tindak lanjutnya.',
            'items.*.id_item_penghapusan.required' => 'Identitas item aset wajib disertakan.',
            'items.*.jalur_penghapusan.required' => 'Tindak lanjut Fakultas untuk aset ini wajib dipilih.',
            'items.*.jalur_penghapusan.in' => 'Tindak lanjut yang dipilih untuk aset ini tidak valid.',
            'items.*.harga_lelang.numeric' => 'Harga lelang harus berupa angka nominal yang valid.',
            'items.*.harga_lelang.min' => 'Harga lelang minimal Rp 0.',
            'items.*.id_ruangan_gudang.exists' => 'Ruangan gudang yang dipilih tidak ditemukan.',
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
