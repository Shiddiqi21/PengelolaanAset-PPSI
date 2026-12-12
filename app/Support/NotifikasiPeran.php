<?php

namespace App\Support;

use App\Http\Controllers\PengajuanController;
use App\Models\ItemPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\User;

/**
 * Menghasilkan daftar notifikasi live (tanpa tabel DB baru) yang 100% disesuaikan
 * dengan peran dan kewenangan masing-masing pengguna (termasuk akun peran ganda).
 */
class NotifikasiPeran
{
    private const BATAS_MAKSIMAL = 15;

    /**
     * @return array{
     *     total: int,
     *     items: list<array{
     *         id: string,
     *         judul: string,
     *         detail: string,
     *         waktu: string,
     *         kategori: string,
     *         nada: string,
     *         href: string
     *     }>
     * }
     */
    public static function untuk(User $user): array
    {
        $items = [];

        // 1. DEKAN (Pimpinan 1)
        if ($user->isDekan()) {
            $antreanDekan = Pengajuan::query()
                ->with('pemohon:id_pengguna,nama_lengkap')
                ->where('status', 'diajukan')
                ->latest('tanggal_pengajuan')
                ->take(8)
                ->get();

            foreach ($antreanDekan as $p) {
                $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                $items[] = [
                    'id' => "dekan-pgj-{$p->id_pengajuan}-{$p->status}",
                    'judul' => "Menunggu persetujuan Dekan: {$p->nomor_pengajuan}",
                    'detail' => "{$jenis} dari ".($p->pemohon?->nama_lengkap ?? 'Kepala Unit'),
                    'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Persetujuan Dekan',
                    'nada' => 'peringatan',
                    'href' => route('pimpinan.persetujuan.show', $p->id_pengajuan, false),
                    'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                ];
            }
        }

        // 2. WAKIL DEKAN II (Pimpinan 2)
        if ($user->isWadek2()) {
            $antreanWadek = Pengajuan::query()
                ->with('pemohon:id_pengguna,nama_lengkap')
                ->whereIn('status', ['disetujui_dekan', 'ditolak_dekan'])
                ->latest('tanggal_pengajuan')
                ->take(8)
                ->get();

            foreach ($antreanWadek as $p) {
                $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                $ditolak = $p->status === 'ditolak_dekan';
                $items[] = [
                    'id' => "wadek-pgj-{$p->id_pengajuan}-{$p->status}",
                    'judul' => ($ditolak ? 'Penolakan Dekan perlu diteruskan: ' : 'Menunggu verifikasi Wadek II: ').$p->nomor_pengajuan,
                    'detail' => "{$jenis} • ".($p->pemohon?->nama_lengkap ?? 'Kepala Unit'),
                    'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Verifikasi Wadek II',
                    'nada' => $ditolak ? 'bahaya' : 'peringatan',
                    'href' => route('pimpinan.persetujuan.show', $p->id_pengajuan, false),
                    'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                ];
            }
        }

        // 3. KEPALA KANTOR
        if ($user->hasRole('kepala-kantor')) {
            $antreanKakan = Pengajuan::query()
                ->with('pemohon:id_pengguna,nama_lengkap')
                ->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2'])
                ->latest('tanggal_pengajuan')
                ->take(8)
                ->get();

            foreach ($antreanKakan as $p) {
                $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                $ditolak = $p->status === 'ditolak_wadek2';
                $items[] = [
                    'id' => "kakan-pgj-{$p->id_pengajuan}-{$p->status}",
                    'judul' => ($ditolak ? 'Pengembalian berkas ditolak: ' : 'Menunggu konfirmasi Kepala Kantor: ').$p->nomor_pengajuan,
                    'detail' => "{$jenis} • ".($p->pemohon?->nama_lengkap ?? 'Kepala Unit'),
                    'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Konfirmasi Kakan',
                    'nada' => $ditolak ? 'bahaya' : 'peringatan',
                    'href' => route('kepala-kantor.pengajuan.show', $p->id_pengajuan, false),
                    'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                ];
            }
        }

        // 4. KASI KEUANGAN & ASET
        if ($user->hasRole('kasi-aset')) {
            $disposisi = Pengajuan::query()
                ->with('pemohon:id_pengguna,nama_lengkap')
                ->where('status', 'diteruskan_kasi')
                ->latest('tanggal_pengajuan')
                ->take(6)
                ->get();

            foreach ($disposisi as $p) {
                $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                $items[] = [
                    'id' => "kasi-disp-{$p->id_pengajuan}",
                    'judul' => "Menunggu disposisi Kasi Aset: {$p->nomor_pengajuan}",
                    'detail' => "{$jenis} • ".($p->pemohon?->nama_lengkap ?? 'Kepala Unit'),
                    'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Disposisi Kasi',
                    'nada' => 'peringatan',
                    'href' => route('kasi-aset.disposisi', absolute: false),
                    'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                ];
            }

            $monitoring = PenerimaanAset::query()
                ->with('vendor:id_vendor,nama_vendor')
                ->where('status_monitoring_kasi', 'menunggu')
                ->latest('id_penerimaan')
                ->take(6)
                ->get();

            foreach ($monitoring as $pen) {
                $jenisLabel = $pen->jenis_penerimaan === 'hibah' ? 'Hibah Langsung' : 'Pengadaan';
                $sumber = $pen->vendor?->nama_vendor ?? $pen->pemberi_barang ?? 'Pemasok';
                $items[] = [
                    'id' => "kasi-mon-{$pen->id_penerimaan}",
                    'judul' => "Penerimaan menunggu monitoring: {$pen->nomor_nota}",
                    'detail' => "{$jenisLabel} • {$sumber}",
                    'waktu' => $pen->tanggal_terima?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'kategori' => 'Monitoring Penerimaan',
                    'nada' => 'info',
                    'href' => route('kasi-aset.monitoring-penerimaan', absolute: false),
                    'sort_ts' => $pen->tanggal_terima?->timestamp ?? 0,
                ];
            }

            $butuhTindakPrb = ItemPerbaikan::query()
                ->with(['aset:id_aset,kode_aset,nama_barang', 'teknisi:id_pengguna,nama_lengkap'])
                ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI)
                ->latest('id_item_perbaikan')
                ->take(5)
                ->get();

            foreach ($butuhTindakPrb as $it) {
                $jenisTindak = StatusPekerjaanTeknisi::labelJenisTindakLanjut($it->jenis_tindak_lanjut) ?? 'Tindak Lanjut Teknisi';
                $items[] = [
                    'id' => "kasi-prb-{$it->id_item_perbaikan}-{$it->status_perbaikan}",
                    'judul' => "{$jenisTindak}: ".($it->aset?->nama_barang ?? 'Aset'),
                    'detail' => ($it->aset?->kode_aset ?? '-').' • Oleh '.($it->teknisi?->nama_lengkap ?? 'Teknisi'),
                    'waktu' => $it->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? 'Menunggu',
                    'kategori' => 'Tindak Lanjut Teknisi',
                    'nada' => $it->status_perbaikan === StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI ? 'bahaya' : 'peringatan',
                    'href' => route('perbaikan.index', ['tab' => 'tindak_lanjut'], false),
                    'sort_ts' => $it->tanggal_mulai?->timestamp ?? now()->timestamp,
                ];
            }

            $butuhTindakPmh = PemeliharaanAset::query()
                ->with(['aset:id_aset,kode_aset,nama_barang', 'pelaksana:id_pengguna,nama_lengkap'])
                ->whereIn('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI)
                ->latest('id_pemeliharaan')
                ->take(5)
                ->get();

            foreach ($butuhTindakPmh as $pmh) {
                $jenisTindak = StatusPekerjaanTeknisi::labelJenisTindakLanjut($pmh->jenis_tindak_lanjut) ?? 'Tindak Lanjut Pemeliharaan';
                $items[] = [
                    'id' => "kasi-pmh-{$pmh->id_pemeliharaan}-{$pmh->status}",
                    'judul' => "{$jenisTindak}: ".($pmh->aset?->nama_barang ?? 'Aset'),
                    'detail' => ($pmh->aset?->kode_aset ?? '-').' • Oleh '.($pmh->pelaksana?->nama_lengkap ?? 'Teknisi'),
                    'waktu' => $pmh->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'kategori' => 'Tindak Lanjut Pemeliharaan',
                    'nada' => $pmh->status === StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI ? 'bahaya' : 'peringatan',
                    'href' => route('pemeliharaan.index', ['tab' => 'tindak_lanjut'], false),
                    'sort_ts' => $pmh->tanggal_jadwal?->timestamp ?? 0,
                ];
            }
        }

        // 5. OPERATOR ASET FAKULTAS
        if ($user->hasRole('operator')) {
            $eksekusi = Pengajuan::query()
                ->with('pemohon:id_pengguna,nama_lengkap')
                ->whereIn('status', ['disetujui_pimpinan', 'diproses'])
                ->latest('tanggal_pengajuan')
                ->take(6)
                ->get();

            foreach ($eksekusi as $p) {
                $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                $href = match ($p->jenis_pengajuan) {
                    'pengadaan' => route('penerimaan.index', absolute: false),
                    'perbaikan' => route('perbaikan.index', absolute: false),
                    'mutasi' => route('mutasi.index', absolute: false),
                    'penghapusan', 'pengembalian' => route('penghapusan.index', absolute: false),
                    default => route('pemeriksaan.index', absolute: false),
                };

                $items[] = [
                    'id' => "op-eks-{$p->id_pengajuan}-{$p->status}",
                    'judul' => "Siap dieksekusi: {$p->nomor_pengajuan}",
                    'detail' => "{$jenis} • ".($p->pemohon?->nama_lengkap ?? 'Unit Kerja'),
                    'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Antrean Eksekusi',
                    'nada' => 'peringatan',
                    'href' => $href,
                    'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                ];
            }

            $jadwalDekat = PemeliharaanAset::query()
                ->with('aset:id_aset,kode_aset,nama_barang')
                ->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF)
                ->whereDate('tanggal_jadwal', '<=', now()->addDays(7)->toDateString())
                ->orderBy('tanggal_jadwal')
                ->take(4)
                ->get();

            foreach ($jadwalDekat as $pmh) {
                $lewat = $pmh->tanggal_jadwal && $pmh->tanggal_jadwal->isPast() && ! $pmh->tanggal_jadwal->isToday();
                $items[] = [
                    'id' => "op-pmh-{$pmh->id_pemeliharaan}-{$pmh->status}",
                    'judul' => ($lewat ? 'Pemeliharaan melewati jadwal: ' : 'Jadwal pemeliharaan terdekat: ').($pmh->aset?->nama_barang ?? 'Aset'),
                    'detail' => ($pmh->aset?->kode_aset ?? '-').' • '.ucfirst((string) $pmh->jenis_pemeliharaan),
                    'waktu' => $pmh->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'kategori' => 'Pemeliharaan',
                    'nada' => $lewat ? 'bahaya' : 'info',
                    'href' => route('pemeliharaan.index', absolute: false),
                    'sort_ts' => $pmh->tanggal_jadwal?->timestamp ?? 0,
                ];
            }
        }

        // 6. KEPALA UNIT / PEMOHON
        if ($user->hasRole('pemohon')) {
            // 6A. Usulan tampungan dari Pegawai/Dosen di unitnya
            if ($user->id_unit) {
                $tampungan = Pengajuan::query()
                    ->with('pemohon:id_pengguna,nama_lengkap')
                    ->where('status', 'draft')
                    ->where('id_pemohon', '!=', $user->id_pengguna)
                    ->whereHas('pemohon', function ($q) use ($user) {
                        $q->where('id_unit', $user->id_unit)
                            ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', PeranNama::PEMOHON));
                    })
                    ->latest('tanggal_pengajuan')
                    ->take(5)
                    ->get();

                foreach ($tampungan as $p) {
                    $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                    $items[] = [
                        'id' => "unit-tampung-{$p->id_pengajuan}",
                        'judul' => "Usulan baru dari anggota unit: {$p->nomor_pengajuan}",
                        'detail' => "{$jenis} oleh ".($p->pemohon?->nama_lengkap ?? 'Pegawai/Dosen'),
                        'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                        'kategori' => 'Usulan Unit',
                        'nada' => 'info',
                        'href' => route('pemohon.pengajuan.show', $p->id_pengajuan, false),
                        'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                    ];
                }
            }

            // 6B. Pengajuan milik Kepala Unit yang dikembalikan untuk revisi
            $drafUnit = Pengajuan::query()
                ->with('riwayatStatus')
                ->where('id_pemohon', $user->id_pengguna)
                ->where('status', 'draft')
                ->latest('tanggal_pengajuan')
                ->take(5)
                ->get()
                ->filter(fn (Pengajuan $p) => $p->is_revisi);

            foreach ($drafUnit as $p) {
                $jenis = PengajuanController::getJenisLabel($p->jenis_pengajuan);
                $items[] = [
                    'id' => "unit-revisi-{$p->id_pengajuan}",
                    'judul' => "Pengajuan perlu revisi: {$p->nomor_pengajuan}",
                    'detail' => "{$jenis} dikembalikan untuk diperbaiki sebelum diajukan ulang.",
                    'waktu' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Perlu Revisi',
                    'nada' => 'bahaya',
                    'href' => route('pemohon.pengajuan.show', $p->id_pengajuan, false),
                    'sort_ts' => $p->tanggal_pengajuan?->timestamp ?? 0,
                ];
            }

            // 6C. Pembaruan status terbaru oleh pejabat lain pada pengajuan unitnya (7 hari terakhir)
            $riwayatUnit = RiwayatStatusPengajuan::query()
                ->with(['pengajuan:id_pengajuan,nomor_pengajuan,jenis_pengajuan', 'pengguna:id_pengguna,nama_lengkap'])
                ->where('id_pengguna', '!=', $user->id_pengguna)
                ->where('waktu', '>=', now()->subDays(7))
                ->whereHas('pengajuan', fn ($q) => $q->where('id_pemohon', $user->id_pengguna))
                ->latest('waktu')
                ->take(4)
                ->get();

            foreach ($riwayatUnit as $r) {
                if (! $r->pengajuan) {
                    continue;
                }
                $meta = PengajuanController::getStatusMeta($r->status_baru, false, $r->pengajuan?->jenis_pengajuan);
                $items[] = [
                    'id' => "unit-upd-{$r->id_riwayat_status}",
                    'judul' => "{$r->pengajuan->nomor_pengajuan} — {$meta['label']}",
                    'detail' => 'Oleh '.($r->pengguna?->nama_lengkap ?? 'Sistem').($r->catatan ? ' • '.$r->catatan : ''),
                    'waktu' => $r->waktu?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Progres Pengajuan',
                    'nada' => $meta['nada'],
                    'href' => route('pemohon.pengajuan.show', $r->id_pengajuan, false),
                    'sort_ts' => $r->waktu?->timestamp ?? 0,
                ];
            }
        }

        // 7. TEKNISI FAKULTAS
        if ($user->hasRole('teknisi')) {
            $tugasPrb = ItemPerbaikan::query()
                ->with(['aset:id_aset,kode_aset,nama_barang', 'pengajuan:id_pengajuan,nomor_pengajuan'])
                ->where('id_teknisi', $user->id_pengguna)
                ->whereIn('status_perbaikan', ['menunggu', 'disetujui', ...StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TEKNISI_AKTIF])
                ->latest('id_item_perbaikan')
                ->take(6)
                ->get();

            foreach ($tugasPrb as $it) {
                $nomor = $it->pengajuan?->nomor_pengajuan ?? 'PRB-'.$it->id_item_perbaikan;
                $meta = StatusPekerjaanTeknisi::metaStatus($it->status_perbaikan);
                $items[] = [
                    'id' => "tek-prb-{$it->id_item_perbaikan}-{$it->status_perbaikan}",
                    'judul' => "Tugas perbaikan ({$meta['label']}): {$nomor}",
                    'detail' => ($it->aset?->kode_aset ?? '-').' • '.($it->aset?->nama_barang ?? 'Aset'),
                    'waktu' => $it->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? 'Segera dikerjakan',
                    'kategori' => 'Tugas Perbaikan',
                    'nada' => $meta['nada'],
                    'href' => route('teknisi.tugas', ['tab' => 'perbaikan'], false),
                    'sort_ts' => $it->tanggal_mulai?->timestamp ?? now()->timestamp,
                ];
            }

            $tugasPmh = PemeliharaanAset::query()
                ->with('aset:id_aset,kode_aset,nama_barang')
                ->where('id_pelaksana', $user->id_pengguna)
                ->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF)
                ->orderBy('tanggal_jadwal')
                ->take(4)
                ->get();

            foreach ($tugasPmh as $pmh) {
                $items[] = [
                    'id' => "tek-pmh-{$pmh->id_pemeliharaan}-{$pmh->status}",
                    'judul' => 'Jadwal pemeliharaan: '.($pmh->aset?->nama_barang ?? 'Aset'),
                    'detail' => ($pmh->aset?->kode_aset ?? '-').' • '.ucfirst((string) $pmh->jenis_pemeliharaan),
                    'waktu' => $pmh->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'kategori' => 'Jadwal Pemeliharaan',
                    'nada' => 'info',
                    'href' => route('teknisi.tugas', ['tab' => 'pemeliharaan'], false),
                    'sort_ts' => $pmh->tanggal_jadwal?->timestamp ?? 0,
                ];
            }
        }

        // 8. PEGAWAI / DOSEN (khusus yang bukan Kepala Unit, agar tidak dobel dengan poin 6)
        if ($user->hasRole('pegawai') && ! $user->hasRole('pemohon')) {
            $riwayatSaya = RiwayatStatusPengajuan::query()
                ->with(['pengajuan:id_pengajuan,nomor_pengajuan,jenis_pengajuan', 'pengguna:id_pengguna,nama_lengkap'])
                ->where('id_pengguna', '!=', $user->id_pengguna)
                ->where('waktu', '>=', now()->subDays(14))
                ->whereHas('pengajuan', fn ($q) => $q->where('id_pemohon', $user->id_pengguna))
                ->latest('waktu')
                ->take(6)
                ->get();

            foreach ($riwayatSaya as $r) {
                if (! $r->pengajuan) {
                    continue;
                }
                $meta = PengajuanController::getStatusMeta($r->status_baru, false, $r->pengajuan?->jenis_pengajuan);
                $items[] = [
                    'id' => "pgw-upd-{$r->id_riwayat_status}",
                    'judul' => "Usulan {$r->pengajuan->nomor_pengajuan}: {$meta['label']}",
                    'detail' => 'Diperbarui oleh '.($r->pengguna?->nama_lengkap ?? 'Kepala Unit'),
                    'waktu' => $r->waktu?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                    'kategori' => 'Usulan Saya',
                    'nada' => $meta['nada'],
                    'href' => route('pegawai.riwayat-pengajuan.show', $r->id_pengajuan, false),
                    'sort_ts' => $r->waktu?->timestamp ?? 0,
                ];
            }
        }

        // 9. ASET PRIBADI (berlaku untuk SEMUA 8 peran: penetapan aset pribadi baru 14 hari terakhir)
        $penetapanBaru = PenempatanAset::query()
            ->with(['aset:id_aset,kode_aset,nama_barang', 'ruangan:id_ruangan,nama_ruangan'])
            ->where('id_pengguna_pj', $user->id_pengguna)
            ->whereNull('tanggal_selesai')
            ->where('tanggal_mulai', '>=', now()->subDays(14))
            ->latest('tanggal_mulai')
            ->take(4)
            ->get();

        foreach ($penetapanBaru as $pen) {
            if (! $pen->aset) {
                continue;
            }
            $items[] = [
                'id' => "pj-aset-{$pen->id_penempatan}",
                'judul' => "Aset pribadi ditetapkan: {$pen->aset->nama_barang}",
                'detail' => "{$pen->aset->kode_aset} • ".($pen->ruangan?->nama_ruangan ?? 'Inventaris FTI'),
                'waktu' => $pen->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'kategori' => 'Aset Pribadi',
                'nada' => 'sukses',
                'href' => route('pegawai.aset.show', $pen->aset->id_aset, false),
                'sort_ts' => $pen->tanggal_mulai?->timestamp ?? 0,
            ];
        }

        // Urutkan terbaru terlebih dahulu, dedup by id, dan batasi agar ringan
        $terurut = collect($items)
            ->unique('id')
            ->sortByDesc('sort_ts')
            ->take(self::BATAS_MAKSIMAL)
            ->map(function (array $item) {
                unset($item['sort_ts']);

                return $item;
            })
            ->values()
            ->all();

        return [
            'total' => count($terurut),
            'items' => $terurut,
        ];
    }
}
