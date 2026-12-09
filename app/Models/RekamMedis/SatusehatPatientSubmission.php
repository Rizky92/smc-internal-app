<?php

namespace App\Models\RekamMedis;

use App\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class SatusehatPatientSubmission extends Model
{
    /**
     * Status pengajuan MPI beserta label tampilannya.
     *
     * @var array<string, string>
     */
    public const STATUSES = [
        'success'   => 'Berhasil',
        'failed'    => 'Gagal',
        'duplicate' => 'Duplikat',
        'rejected'  => 'Ditolak',
    ];

    protected $connection = 'mysql_smc';

    protected $table = 'satusehat_patient_submissions';

    protected $guarded = [];

    protected $casts = [
        'http_status'      => 'integer',
        'duration_ms'      => 'integer',
        'request_payload'  => 'array',
        'response_payload' => 'array',
    ];

    protected $searchColumns = [
        'satusehat_patient_submissions.no_rkm_medis',
        'satusehat_patient_submissions.nama',
        'satusehat_patient_submissions.ihs_number',
    ];

    protected $sortColumns = [
        'created_at',
        'no_rkm_medis',
        'nama',
        'ihs_number',
        'status',
        'environment',
        'http_status',
        'duration_ms',
        'submitted_by',
    ];

    /**
     * Log pengajuan MPI pada rentang tanggal dan status tertentu.
     */
    public function scopeLogPengajuan(
        Builder $query,
        string $tglAwal = '',
        string $tglAkhir = '',
        string $status = 'semua'
    ): Builder {
        if (empty($tglAwal)) {
            $tglAwal = now()->startOfMonth()->toDateString();
        }

        if (empty($tglAkhir)) {
            $tglAkhir = now()->endOfMonth()->toDateString();
        }

        return $query
            ->whereBetween('satusehat_patient_submissions.created_at', [
                $tglAwal.' 00:00:00',
                $tglAkhir.' 23:59:59.999999',
            ])
            ->when($status !== 'semua', fn (Builder $query): Builder => $query
                ->where('satusehat_patient_submissions.status', $status))
            ->orderByDesc('satusehat_patient_submissions.created_at');
    }

    public function getStatusLabelAttribute(): string
    {
        return static::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function getEnvironmentLabelAttribute(): string
    {
        return ucfirst((string) $this->environment);
    }

    /**
     * NIK disimpan plaintext untuk penelusuran, tetapi selalu ditampilkan
     * ter-mask di UI.
     */
    public function getNikTerMaskAttribute(): string
    {
        $nik = (string) $this->nik;

        if (strlen($nik) <= 8) {
            return $nik;
        }

        return substr($nik, 0, 4).str_repeat('*', strlen($nik) - 8).substr($nik, -4);
    }
}
