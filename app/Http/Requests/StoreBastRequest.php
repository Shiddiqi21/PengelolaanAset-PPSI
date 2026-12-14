<?php

namespace App\Http\Requests;

use App\Models\BeritaAcara;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreBastRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->hasAnyRole('operator', 'kasi-aset') || $user->hasRole('admin'));
    }

    public function rules(): array
    {
        $beritaAcara = $this->route('beritaAcara');
        $idBast = $beritaAcara instanceof BeritaAcara ? $beritaAcara->id_bast : $beritaAcara;

        return [
            'nomor_bast' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('berita_acara', 'nomor_bast')->ignore($idBast, 'id_bast'),
            ],
            'jenis_bast' => [
                'required',
                'string',
                Rule::in([
                    'penerimaan',
                    'hibah',
                    'mutasi',
                    'pengembalian',
                    'transfer_keluar',
                    'penjualan',
                    'lelang',
                    'penghapusan',
                    'manual',
                ]),
            ],
            'judul_bast' => ['nullable', 'string', 'max:255'],
            'format_template' => ['nullable', 'string', Rule::in(['serah_terima', 'transfer_keluar'])],
            'id_penerimaan' => ['nullable', 'exists:penerimaan_aset,id_penerimaan'],
            'id_pengajuan' => ['nullable', 'exists:pengajuan,id_pengajuan'],
            'tanggal_bast' => ['required', 'date'],

            'pihak_pertama' => ['required', 'string', 'max:255'],
            'pihak_pertama_nip' => ['nullable', 'string', 'max:50'],
            'pihak_pertama_jabatan' => ['nullable', 'string', 'max:150'],
            'pihak_pertama_unit' => ['nullable', 'string', 'max:200'],
            'pihak_pertama_selaku' => ['nullable', 'string', 'max:200'],

            'pihak_kedua' => ['required', 'string', 'max:255'],
            'pihak_kedua_nip' => ['nullable', 'string', 'max:50'],
            'pihak_kedua_jabatan' => ['nullable', 'string', 'max:150'],
            'pihak_kedua_unit' => ['nullable', 'string', 'max:200'],
            'pihak_kedua_selaku' => ['nullable', 'string', 'max:200'],

            'keterangan' => ['nullable', 'string', 'max:1000'],
            'dasar_hukum' => ['nullable', 'string', 'max:1000'],
            'ketentuan' => ['nullable', 'string', 'max:3000'],

            'tampilkan_mengetahui' => ['nullable', 'boolean'],
            'mengetahui_nama' => ['nullable', 'string', 'max:150'],
            'mengetahui_nip' => ['nullable', 'string', 'max:50'],
            'mengetahui_jabatan' => ['nullable', 'string', 'max:150'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.id_aset' => ['nullable', 'exists:aset,id_aset'],
            'items.*.kode_aset' => ['nullable', 'string', 'max:100'],
            'items.*.nama_barang' => ['required', 'string', 'max:255'],
            'items.*.spesifikasi' => ['nullable', 'string', 'max:1000'],
            'items.*.nomor_seri' => ['nullable', 'string', 'max:100'],
            'items.*.tahun_pembuatan' => ['nullable', 'string', 'max:20'],
            'items.*.tahun_perolehan' => ['nullable', 'string', 'max:30'],
            'items.*.nilai_perolehan' => ['nullable', 'numeric', 'min:0'],
            'items.*.jumlah' => ['required', 'integer', 'min:1'],
            'items.*.satuan' => ['nullable', 'string', 'max:50'],
            'items.*.kondisi' => ['required', 'string', 'max:50'],
            'items.*.keterangan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $nama1 = $this->normalisasiNamaPihak($this->input('pihak_pertama'));
            $nama2 = $this->normalisasiNamaPihak($this->input('pihak_kedua'));

            if ($nama1 !== '' && $nama2 !== '' && $nama1 === $nama2) {
                $validator->errors()->add(
                    'pihak_kedua',
                    'Pihak Kedua (yang menerima) tidak boleh orang atau instansi yang sama dengan Pihak Pertama (yang menyerahkan).'
                );
            }

            $nip1 = $this->normalisasiNipPihak($this->input('pihak_pertama_nip'));
            $nip2 = $this->normalisasiNipPihak($this->input('pihak_kedua_nip'));

            if ($nip1 !== '' && $nip2 !== '' && $nip1 === $nip2) {
                $validator->errors()->add(
                    'pihak_kedua_nip',
                    'NIP/Identitas Pihak Kedua tidak boleh sama dengan NIP/Identitas Pihak Pertama.'
                );
            }

            if ($this->boolean('tampilkan_mengetahui')) {
                $namaMengetahui = $this->normalisasiNamaPihak($this->input('mengetahui_nama'));
                $nipMengetahui = $this->normalisasiNipPihak($this->input('mengetahui_nip'));

                if ($namaMengetahui === '') {
                    $validator->errors()->add(
                        'mengetahui_nama',
                        'Nama Pejabat Mengetahui wajib diisi jika blok tanda tangan "Mengetahui" diaktifkan.'
                    );
                } else {
                    if (
                        ($nama1 !== '' && $namaMengetahui === $nama1)
                        || ($nipMengetahui !== '' && $nip1 !== '' && $nipMengetahui === $nip1)
                    ) {
                        $validator->errors()->add(
                            'mengetahui_nama',
                            'Pejabat "Mengetahui" tidak boleh orang yang sama dengan Pihak Pertama (yang menyerahkan).'
                        );
                    }

                    if (
                        ($nama2 !== '' && $namaMengetahui === $nama2)
                        || ($nipMengetahui !== '' && $nip2 !== '' && $nipMengetahui === $nip2)
                    ) {
                        $validator->errors()->add(
                            'mengetahui_nama',
                            'Pejabat "Mengetahui" tidak boleh orang yang sama dengan Pihak Kedua (yang menerima).'
                        );
                    }
                }
            }

            $items = $this->input('items', []);
            if (is_array($items)) {
                $seenAsetIds = [];
                foreach ($items as $idx => $item) {
                    if (! is_array($item) || empty($item['id_aset'])) {
                        continue;
                    }
                    $idAset = (int) $item['id_aset'];
                    if (in_array($idAset, $seenAsetIds, true)) {
                        $validator->errors()->add(
                            "items.{$idx}.id_aset",
                            'Aset master ini sudah dipilih pada baris lain di dalam BAST yang sama.'
                        );
                    } else {
                        $seenAsetIds[] = $idAset;
                    }
                }
            }
        });
    }

    private function normalisasiNamaPihak(mixed $nilai): string
    {
        $teks = preg_replace('/\s+/u', ' ', trim((string) $nilai)) ?? '';

        return mb_strtolower($teks, 'UTF-8');
    }

    private function normalisasiNipPihak(mixed $nilai): string
    {
        $teks = trim((string) $nilai);
        if ($teks === '' || $teks === '-') {
            return '';
        }

        return mb_strtolower(preg_replace('/[\s.\-\/]+/u', '', $teks) ?? '', 'UTF-8');
    }

    public function messages(): array
    {
        return [
            'nomor_bast.unique' => 'Nomor BAST tersebut sudah terdaftar. Gunakan nomor lain atau kosongkan untuk penomoran otomatis.',
            'jenis_bast.required' => 'Pilih jenis BAST yang akan disusun.',
            'jenis_bast.in' => 'Jenis BAST tidak valid.',
            'id_penerimaan.exists' => 'Data penerimaan aset tidak ditemukan.',
            'id_pengajuan.exists' => 'Data pengajuan referensi tidak ditemukan.',
            'tanggal_bast.required' => 'Tanggal pelaksanaan BAST wajib diisi.',
            'tanggal_bast.date' => 'Format tanggal BAST tidak valid.',
            'pihak_pertama.required' => 'Nama Pihak Pertama (yang menyerahkan) wajib diisi.',
            'pihak_kedua.required' => 'Nama Pihak Kedua (yang menerima) wajib diisi.',
            'items.required' => 'Daftar rincian aset tidak boleh kosong.',
            'items.min' => 'Minimal harus terdapat 1 baris barang/aset dalam BAST.',
            'items.*.nama_barang.required' => 'Nama barang pada rincian aset wajib diisi.',
            'items.*.jumlah.required' => 'Jumlah unit aset wajib diisi.',
            'items.*.kondisi.required' => 'Kondisi fisik aset wajib ditentukan.',
        ];
    }
}
