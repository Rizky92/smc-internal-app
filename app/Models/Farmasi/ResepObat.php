<?php

namespace App\Models\Farmasi;

use App\Database\Eloquent\Model;
use App\Models\Perawatan\RegistrasiPasien;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResepObat extends Model
{
    protected $connection = 'mysql_sik';

    protected $primaryKey = 'no_resep';

    protected $keyType = 'string';

    protected $table = 'resep_obat';

    public $incrementing = false;

    public $timestamps = false;

    protected $searchColumns = [
        'no_resep',
        'no_rawat',
        'status',
        'kd_dokter',
    ];

    public function registrasi(): BelongsTo
    {
        return $this->belongsTo(RegistrasiPasien::class, 'no_rawat', 'no_rawat');
    }

    public function pemberian(): HasMany
    {
        return $this->hasMany(PemberianObat::class, 'no_rawat', 'no_rawat');
    }

    public function detail(): BelongsToMany
    {
        return $this->belongsToMany(Obat::class, 'resep_dokter', 'no_resep', 'kode_brng', 'no_resep', 'kode_brng')
            ->withPivot('jml');
    }

    public function scopeJenisKunjungan(Builder $query, string $jenisKunjungan = 'semua'): Builder
    {
        $joinedTables = collect($query->toBase()->joins);

        if ($joinedTables->doesntContain(fn (JoinClause $join): bool => $join->table === 'reg_periksa')) {
            return $query;
        }

        return $query
            ->when($jenisKunjungan !== 'semua', function (Builder $query) use ($jenisKunjungan) {
                switch (Str::lower($jenisKunjungan)) {
                    case 'ralan':
                        return $query->where('resep_obat.status', 'Ralan')
                            ->where('reg_periksa.kd_poli', '!=', 'IGDK');
                    case 'ranap':
                        return $query->where('resep_obat.status', 'Ranap');
                    case 'igd':
                        return $query->where('resep_obat.status', 'Ralan')
                            ->where('reg_periksa.kd_poli', '=', 'IGDK');
                }
            });
    }

    /**
     * Resep BPJS tervalidasi yang belum memiliki SJP Apotek (no_sjp), per resep.
     *
     * Status dihitung per SEP: selama bridging_apotek_bpjs tidak memiliki baris
     * untuk no_sep tersebut, resep dianggap belum terbridging.
     */
    public function scopeResepBpjsBelumTerbridging(Builder $query, string $tglAwal, string $tglAkhir): Builder
    {
        if (empty($tglAwal)) {
            $tglAwal = now()->startOfMonth()->toDateString();
        }

        if (empty($tglAkhir)) {
            $tglAkhir = now()->endOfMonth()->toDateString();
        }

        $this->addSearchConditions([
            'resep_obat.no_resep',
            'pasien.nm_pasien',
            'poliklinik.nm_poli',
            'detail_pemberian_obat.kode_brng',
            'databarang.nama_brng',
            'bridging_sep.no_sep',
            'bridging_sep.nomr',
            'bridging_sep.no_kartu',
        ]);

        $this->addRawColumns([
            'detail_obat'       => DB::raw("group_concat(concat(detail_pemberian_obat.kode_brng, ' - ', databarang.nama_brng, ' (', detail_pemberian_obat.jml + 0, ')') order by databarang.nama_brng, detail_pemberian_obat.kode_brng separator '\n')"),
            'total_harga_resep' => DB::raw('sum(detail_pemberian_obat.total)'),
            'waktu_validasi'    => DB::raw("concat(resep_obat.tgl_perawatan, ' ', resep_obat.jam)"),
        ]);

        $sqlSelect = <<<'SQL'
            resep_obat.no_resep no_resep,
            concat(resep_obat.tgl_perawatan, ' ', resep_obat.jam) waktu_validasi,
            pasien.nm_pasien nama_pasien,
            poliklinik.nm_poli nm_poli,
            group_concat(
                concat(detail_pemberian_obat.kode_brng, ' - ', databarang.nama_brng, ' (', detail_pemberian_obat.jml + 0, ')')
                order by databarang.nama_brng, detail_pemberian_obat.kode_brng
                separator '\n'
            ) detail_obat,
            sum(detail_pemberian_obat.total) total_harga_resep,
            bridging_sep.no_sep no_sep,
            bridging_sep.nomr no_rm,
            bridging_sep.no_kartu no_kartu
        SQL;

        return $query
            ->selectRaw($sqlSelect)
            ->withCasts(['total_harga_resep' => 'float'])
            ->join('bridging_sep', 'bridging_sep.no_rawat', '=', 'resep_obat.no_rawat')
            ->join('reg_periksa', 'reg_periksa.no_rawat', '=', 'bridging_sep.no_rawat')
            ->leftJoin('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->leftJoin('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
            ->join('detail_pemberian_obat', function (JoinClause $join): void {
                $join->on('detail_pemberian_obat.no_rawat', '=', 'resep_obat.no_rawat')
                    ->on('detail_pemberian_obat.tgl_perawatan', '=', 'resep_obat.tgl_perawatan')
                    ->on('detail_pemberian_obat.jam', '=', 'resep_obat.jam');
            })
            ->join('databarang', 'databarang.kode_brng', '=', 'detail_pemberian_obat.kode_brng')
            ->whereNotExists(function (QueryBuilder $query): void {
                $query->select(DB::raw(1))
                    ->from('bridging_apotek_bpjs')
                    ->whereColumn('bridging_apotek_bpjs.no_sep', '=', 'bridging_sep.no_sep');
            })
            ->where('resep_obat.tgl_perawatan', '>', '0000-00-00')
            ->whereBetween('resep_obat.tgl_perawatan', [$tglAwal, $tglAkhir])
            ->where('resep_obat.status', 'ralan')
            ->where('bridging_sep.jnspelayanan', '2')
            ->whereNotIn('reg_periksa.kd_poli', ['IGDK', 'U0026'])
            ->groupBy([
                'resep_obat.no_resep',
                'resep_obat.no_rawat',
                'resep_obat.tgl_perawatan',
                'resep_obat.jam',
                'bridging_sep.no_sep',
                'bridging_sep.nomr',
                'bridging_sep.no_kartu',
                'pasien.nm_pasien',
                'poliklinik.nm_poli',
            ])
            ->orderByDesc('resep_obat.tgl_perawatan')
            ->orderByDesc('resep_obat.jam')
            ->orderBy('resep_obat.no_resep');
    }

    public function scopeKunjunganResep(Builder $query, string $jenisResep = 'umum', string $tglAwal = '', string $tglAkhir = '', string $shift = 'Pagi'): Builder
    {
        if (empty($tglAwal)) {
            $tglAwal = now()->startOfMonth()->toDateString();
        }

        if (empty($tglAkhir)) {
            $tglAkhir = now()->endOfMonth()->toDateString();
        }

        $tglAwal = carbon_immutable($tglAwal);
        $tglAkhir = carbon_immutable($tglAkhir);

        $waktuShift = DB::connection('mysql_sik')
            ->table('closing_kasir')
            ->where('shift', $shift)
            ->first(['jam_masuk', 'jam_pulang']);

        $sqlSelect = <<<'SQL'
            resep_obat.tgl_perawatan,
            concat(resep_obat.tgl_perawatan, ' ', resep_obat.jam) as waktu_validasi,
            nullif(concat(resep_obat.tgl_penyerahan, ' ', resep_obat.jam_penyerahan), '0000-00-00 00:00:00') as waktu_penyerahan,
            resep_obat.no_resep,
            pasien.no_rkm_medis,
            pasien.nm_pasien,
            penjab.png_jawab,
            resep_obat.status,
            dokter.nm_dokter,
            poliklinik.nm_poli,
            (select round(sum(detail_pemberian_obat.total)) from detail_pemberian_obat where detail_pemberian_obat.no_rawat = resep_obat.no_rawat and detail_pemberian_obat.tgl_perawatan = resep_obat.tgl_perawatan and detail_pemberian_obat.jam = resep_obat.jam) as total,
            (select count(*) from detail_pemberian_obat where detail_pemberian_obat.no_rawat = resep_obat.no_rawat and detail_pemberian_obat.tgl_perawatan = resep_obat.tgl_perawatan and detail_pemberian_obat.jam = resep_obat.jam) as jumlah,
            (select round(sum(obat_racikan.jml_dr)) from obat_racikan where obat_racikan.no_rawat = resep_obat.no_rawat and obat_racikan.tgl_perawatan = resep_obat.tgl_perawatan and obat_racikan.jam = resep_obat.jam) as jml_dr
            SQL;

        $this->addSearchConditions([
            'pasien.no_rkm_medis',
            'pasien.nm_pasien',
            'penjab.png_jawab',
            'dokter.nm_dokter',
            'poliklinik.nm_poli',
        ]);

        return $query
            ->selectRaw($sqlSelect)
            ->withCasts(['total' => 'float'])
            ->join('reg_periksa', 'resep_obat.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'reg_periksa.no_rkm_medis', '=', 'pasien.no_rkm_medis')
            ->join('penjab', 'reg_periksa.kd_pj', '=', 'penjab.kd_pj')
            ->join('dokter', 'resep_obat.kd_dokter', '=', 'dokter.kd_dokter')
            ->join('poliklinik', 'reg_periksa.kd_poli', '=', 'poliklinik.kd_poli')
            ->where(function ($q) use ($tglAwal, $tglAkhir, $waktuShift, $shift) {
                while ($tglAwal->lessThanOrEqualTo($tglAkhir)) {
                    $jamMasuk = $tglAwal->setTimeFromTimeString($waktuShift->jam_masuk);
                    $jamPulang = $tglAwal->setTimeFromTimeString($waktuShift->jam_pulang);

                    if ($shift === 'Malam') {
                        $jamPulang = $tglAwal->addDay()->setTimeFromTimeString($waktuShift->jam_pulang);
                    }

                    $q->orWhereBetween(DB::raw("concat(resep_obat.tgl_perawatan, ' ', resep_obat.jam)"), [$jamMasuk, $jamPulang]);
                    $tglAwal = $tglAwal->addDay();
                }
            })
            ->where('resep_obat.tgl_perawatan', '>', '0000-00-00')
            ->when($jenisResep === 'racikan', fn ($q) => $q->whereExists(fn ($q) => $q
                ->from('detail_obat_racikan')
                ->whereColumn('detail_obat_racikan.no_rawat', 'resep_obat.no_rawat')
                ->whereColumn('detail_obat_racikan.tgl_perawatan', 'resep_obat.tgl_perawatan')
                ->whereColumn('detail_obat_racikan.jam', 'resep_obat.jam')));
    }

    public function scopePenggunaanObatPerDokter(Builder $query, string $tglAwal = '', string $tglAkhir = ''): Builder
    {
        if (empty($tglAwal)) {
            $tglAwal = now()->startOfMonth()->toDateString();
        }

        if (empty($tglAkhir)) {
            $tglAkhir = now()->endOfMonth()->toDateString();
        }

        $sqlSelect = <<<'SQL'
            resep_obat.no_resep,
            resep_obat.no_rawat,
            resep_obat.tgl_perawatan,
            resep_obat.jam,
            databarang.nama_brng,
            kategori_barang.nama,
            detail_pemberian_obat.jml,
            dokter.nm_dokter,
            case when reg_periksa.status_lanjut = 'Ranap' then (select group_concat(distinct dokter.nm_dokter separator ', ') from dpjp_ranap join dokter on dpjp_ranap.kd_dokter = dokter.kd_dokter where dpjp_ranap.no_rawat = resep_obat.no_rawat) else (select nm_dokter from dokter where kd_dokter = reg_periksa.kd_dokter) end as dpjp,
            resep_obat.status,
            poliklinik.nm_poli,
            penjab.png_jawab,
            detail_pemberian_obat.biaya_obat,
            detail_pemberian_obat.total
            SQL;

        $this->addSearchConditions([
            'resep_obat.no_resep',
            'resep_obat.no_rawat',
            'databarang.nama_brng',
            'kategori_barang.nama',
            'dokter.kd_dokter',
            'dokter.nm_dokter',
            'resep_obat.status',
            'poliklinik.nm_poli',
            'reg_periksa.kd_pj',
            'penjab.png_jawab',
        ]);

        return $query
            ->selectRaw($sqlSelect)
            ->withCasts(['jml' => 'float'])
            ->join('reg_periksa', 'resep_obat.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('penjab', 'reg_periksa.kd_pj', '=', 'penjab.kd_pj')
            ->leftJoin('poliklinik', 'reg_periksa.kd_poli', '=', 'poliklinik.kd_poli')
            ->leftJoin('dokter', 'resep_obat.kd_dokter', '=', 'dokter.kd_dokter')
            ->leftJoin('detail_pemberian_obat', 'reg_periksa.no_rawat', '=', 'detail_pemberian_obat.no_rawat')
            ->leftJoin('databarang', 'detail_pemberian_obat.kode_brng', '=', 'databarang.kode_brng')
            ->leftJoin('kategori_barang', 'databarang.kode_kategori', '=', 'kategori_barang.kode')
            ->whereColumn('detail_pemberian_obat.tgl_perawatan', 'resep_obat.tgl_perawatan')
            ->whereColumn('detail_pemberian_obat.jam', 'resep_obat.jam')
            ->whereBetween('resep_obat.tgl_perawatan', [$tglAwal, $tglAkhir]);
    }

    public function scopeKunjunganPerPoli(Builder $query, string $tglAwal = '', string $tglAkhir = '', string $statusLanjut = 'semua'): Builder
    {
        if (empty($tglAwal)) {
            $tglAwal = now()->startOfMonth()->toDateString();
        }

        if (empty($tglAkhir)) {
            $tglAkhir = now()->endofMonth()->toDateString();
        }

        $sqlSelect = <<<'SQL'
            resep_obat.no_rawat,
            resep_obat.no_resep,
            pasien.nm_pasien,
            concat(reg_periksa.umurdaftar, ' ', reg_periksa.sttsumur) umur,
            resep_obat.tgl_perawatan,
            resep_obat.jam,
            dokter_peresep.nm_dokter nm_dokter_peresep,
            dokter_poli.nm_dokter nm_dokter_poli,
            reg_periksa.status_lanjut,
            poliklinik.nm_poli
            SQL;

        $this->addSearchConditions([
            'resep_obat.no_rawat',
            'resep_obat.no_resep',
            'pasien.nm_pasien',
            'dokter_peresep.nm_dokter',
            'dokter_poli.nm_dokter',
            'reg_periksa.status_lanjut',
            'poliklinik.nm_poli',
        ]);

        $this->addRawColumns([
            'umur'              => DB::raw("concat(reg_periksa.umurdaftar, ' ', reg_periksa.sttsumur)"),
            'nm_dokter_peresep' => 'dokter_peresep.nm_dokter',
            'nm_dokter_poli'    => 'dokter_poli.nm_dokter',
        ]);

        return $query
            ->selectRaw($sqlSelect)
            ->leftJoin('reg_periksa', 'resep_obat.no_rawat', '=', 'reg_periksa.no_rawat')
            ->leftJoin('pasien', 'reg_periksa.no_rkm_medis', '=', 'pasien.no_rkm_medis')
            ->leftJoin('poliklinik', 'reg_periksa.kd_poli', '=', 'poliklinik.kd_poli')
            ->leftJoin('dokter as dokter_poli', 'reg_periksa.kd_dokter', '=', 'dokter_poli.kd_dokter')
            ->leftJoin('dokter as dokter_peresep', 'resep_obat.kd_dokter', '=', 'dokter_peresep.kd_dokter')
            ->whereBetween('resep_obat.tgl_perawatan', [$tglAwal, $tglAkhir])
            ->when($statusLanjut !== 'semua', fn (Builder $q): Builder => $q->where('reg_periksa.status_lanjut', $statusLanjut));
    }

    public function scopeAntreanFarmasiRawatJalan(Builder $query, string $kategori = ''): Builder
    {
        $sqlSelect = <<<'SQL'
            poliklinik.nm_poli,
            pasien.nm_pasien, 
            resep_obat.jam as jam_validasi,
            dokter.nm_dokter
        SQL;

        return $query
            ->selectRaw($sqlSelect)
            ->addSelect(DB::raw('EXISTS(SELECT 1 FROM resep_dokter_racikan WHERE resep_dokter_racikan.no_resep = resep_obat.no_resep) as is_racikan'))
            ->join('reg_periksa', 'resep_obat.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'reg_periksa.no_rkm_medis', '=', 'pasien.no_rkm_medis')
            ->join('dokter', 'reg_periksa.kd_dokter', '=', 'dokter.kd_dokter')
            ->join('poliklinik', 'reg_periksa.kd_poli', '=', 'poliklinik.kd_poli')
            ->where('resep_obat.tgl_peresepan', '=', DB::raw('current_date()'))
            ->where('resep_obat.jam', '!=', '00:00:00')
            ->where('resep_obat.jam_peresepan', '!=', '00:00:00')
            ->where(fn (Builder $query): Builder => $query
                ->when($kategori == 'pengerjaan', fn (Builder $q): Builder => $q->where('resep_obat.jam_penyerahan', '=', '00:00:00'))
                ->when($kategori == 'penyerahan', fn (Builder $q): Builder => $q->where('resep_obat.jam_penyerahan', '!=', '00:00:00'))
            )
            ->whereBetween('resep_obat.jam', [
                DB::raw('current_time - interval 120 minute'),
                DB::raw('current_time'),
            ])
            ->where('resep_obat.status', '=', 'ralan')
            ->where('reg_periksa.kd_poli', '!=', 'IGDK')
            ->orderByDesc('resep_obat.jam');
    }

    public function scopeKunjunganPasien(Builder $query, string $jenisPerawatan = 'semua', string $year = '2022'): Builder
    {
        $sqlSelect = <<<'SQL'
            count(resep_obat.no_resep) jumlah,
            month(resep_obat.tgl_perawatan) bulan
            SQL;

        return $query
            ->selectRaw($sqlSelect)
            ->withCasts(['jumlah' => 'int', 'bulan' => 'int'])
            ->leftJoin('reg_periksa', 'resep_obat.no_rawat', '=', 'reg_periksa.no_rawat')
            ->whereBetween('resep_obat.tgl_perawatan', ["{$year}-01-01", "{$year}-12-31"])
            ->jenisKunjungan($jenisPerawatan)
            ->groupByRaw('month(resep_obat.tgl_perawatan)');
    }

    public function scopeRincianKunjunganRalan(Builder $query, string $tglAwal = '', string $tglAkhir = ''): Builder
    {
        if (empty($tglAwal)) {
            $tglAwal = now()->startOfMonth()->toDateString();
        }

        if (empty($tglAkhir)) {
            $tglAkhir = now()->endofMonth()->toDateString();
        }

        $sqlSelect = <<<'SQL'
            resep_obat.tgl_perawatan,
            resep_obat.no_resep,
            resep_obat.no_rawat,
            pasien.nm_pasien,
            penjab.png_jawab,
            resep_obat.status,
            dokter.nm_dokter,
            databarang.kode_brng, 
            databarang.nama_brng,
            detail_pemberian_obat.biaya_obat,
            detail_pemberian_obat.jml,
            detail_pemberian_obat.total,
            (select round(sum(detail_pemberian_obat.total)) from detail_pemberian_obat where detail_pemberian_obat.no_rawat = resep_obat.no_rawat and detail_pemberian_obat.tgl_perawatan = resep_obat.tgl_perawatan and detail_pemberian_obat.jam = resep_obat.jam) as total_harga 
            SQL;

        $this->addSearchConditions([
            'resep_obat.no_resep',
            'resep_obat.no_rawat',
            'dokter.nm_dokter',
            'databarang.nama_brng',
            'resep_obat.status',
        ]);

        return $query
            ->selectRaw($sqlSelect)
            ->withCasts(['total' => 'float', 'biaya_obat' => 'float', 'total_harga' => 'float'])
            ->join('reg_periksa', 'resep_obat.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'reg_periksa.no_rkm_medis', '=', 'pasien.no_rkm_medis')
            ->join('penjab', 'reg_periksa.kd_pj', '=', 'penjab.kd_pj')
            ->join('dokter', 'resep_obat.kd_dokter', '=', 'dokter.kd_dokter')
            ->join('detail_pemberian_obat', fn (JoinClause $join) => $join
                ->on('resep_obat.no_rawat', '=', 'detail_pemberian_obat.no_rawat')
                ->on('resep_obat.tgl_perawatan', '=', 'detail_pemberian_obat.tgl_perawatan')
                ->on('resep_obat.jam', '=', 'detail_pemberian_obat.jam'))
            ->join('databarang', 'detail_pemberian_obat.kode_brng', '=', 'databarang.kode_brng')
            ->whereBetween('resep_obat.tgl_perawatan', [$tglAwal, $tglAkhir])
            ->where('resep_obat.status', 'ralan')
            ->where('tgl_peresepan', '>', '0000-00-00')
            ->where('reg_periksa.kd_poli', '!=', 'IGDK');
    }

    public static function kunjunganPasienRalan(string $year = '2022'): array
    {
        $data = static::kunjunganPasien('ralan', $year)->pluck('jumlah', 'bulan');

        return map_bulan($data);
    }

    public static function kunjunganPasienRanap(string $year = '2022'): array
    {
        $data = static::kunjunganPasien('ranap', $year)->pluck('jumlah', 'bulan');

        return map_bulan($data);
    }

    public static function kunjunganPasienIGD(string $year = '2022'): array
    {
        $data = static::kunjunganPasien('IGD', $year)->pluck('jumlah', 'bulan');

        return map_bulan($data);
    }
}
