<?php

namespace Tests\Feature\RekamMedis;

use App\Livewire\Pages\RekamMedis\MasterPatientIndex;
use App\Models\Aplikasi\Permission;
use App\Models\Aplikasi\User;
use App\Models\RekamMedis\SatusehatPatientSubmission;
use App\Support\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MasterPatientIndexTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = User::findByNRP('88888888');

        SatusehatPatientSubmission::query()->delete();
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        parent::tearDown();
    }

    public function test_permission_baca_dan_buat_master_patient_index_terdaftar(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'rekam-medis.master-patient-index.read'], 'mysql_smc');
        $this->assertDatabaseHas('permissions', ['name' => 'rekam-medis.master-patient-index.create'], 'mysql_smc');
    }

    public function test_pengguna_tanpa_izin_baca_tidak_bisa_membuka_halaman(): void
    {
        $user = User::findByNRP('150809');

        $this->actingAs($user)
            ->get('admin/rekam-medis/master-patient-index')
            ->assertNotFound();
    }

    public function test_pengguna_dengan_izin_baca_bisa_membuka_halaman(): void
    {
        $this->beriIzin('rekam-medis.master-patient-index.read');

        $this->actingAs($this->user)
            ->get('admin/rekam-medis/master-patient-index')
            ->assertOk()
            ->assertSeeLivewire(MasterPatientIndex::class);
    }

    public function test_menu_master_patient_index_hanya_muncul_untuk_pemegang_izin_baca(): void
    {
        $this->assertFalse($this->menuMasterPatientIndex(Menu::all($this->user))['hasAnyPermissions']);

        $this->beriIzin('rekam-medis.master-patient-index.read');

        $this->assertTrue($this->menuMasterPatientIndex(Menu::all($this->user))['hasAnyPermissions']);
    }

    public function test_halaman_menampilkan_kolom_log_pengajuan(): void
    {
        $this->beriIzin('rekam-medis.master-patient-index.read');

        $this->buatLog([
            'no_rkm_medis'    => 'RM-MPI-001',
            'nama'            => 'Pasien Uji MPI',
            'nik'             => '1234567890125678',
            'ihs_number'      => 'IHS-001',
            'status'          => 'success',
            'environment'     => 'development',
            'http_status'     => 201,
            'duration_ms'     => 1250,
            'submitted_by'    => '88888888',
            'created_at'      => '2026-12-08 10:00:00',
        ]);

        Livewire::actingAs($this->user)
            ->test(MasterPatientIndex::class)
            ->call('loadProperties')
            ->assertSee('Waktu')
            ->assertSee('No. RM')
            ->assertSee('Nama')
            ->assertSee('NIK')
            ->assertSee('No. IHS')
            ->assertSee('Status')
            ->assertSee('Lingkungan')
            ->assertSee('HTTP Status')
            ->assertSee('Durasi')
            ->assertSee('Operator')
            ->assertSee('RM-MPI-001')
            ->assertSee('Pasien Uji MPI')
            ->assertSee('1234********5678')
            ->assertDontSee('1234567890125678')
            ->assertSee('IHS-001')
            ->assertSee('Berhasil')
            ->assertSee('Development')
            ->assertSee('201')
            ->assertSee('1250 ms')
            ->assertSee('88888888');
    }

    public function test_filter_rentang_tanggal_mempersempit_baris(): void
    {
        $this->beriIzin('rekam-medis.master-patient-index.read');

        $this->buatLog([
            'no_rkm_medis' => 'RM-MPI-LAMA',
            'nama'         => 'Pasien Di Luar Periode',
            'status'       => 'success',
            'created_at'   => '2026-12-01 08:00:00',
        ]);

        $this->buatLog([
            'no_rkm_medis' => 'RM-MPI-BARU',
            'nama'         => 'Pasien Dalam Periode',
            'status'       => 'success',
            'created_at'   => '2026-12-05 08:00:00',
        ]);

        Livewire::actingAs($this->user)
            ->test(MasterPatientIndex::class)
            ->call('loadProperties')
            ->set('tglAwal', '2026-12-04')
            ->set('tglAkhir', '2026-12-06')
            ->call('searchData')
            ->assertSee('RM-MPI-BARU')
            ->assertDontSee('RM-MPI-LAMA');
    }

    public function test_filter_status_mempersempit_baris(): void
    {
        $this->beriIzin('rekam-medis.master-patient-index.read');

        $this->buatLog([
            'no_rkm_medis' => 'RM-MPI-SUKSES',
            'status'       => 'success',
            'created_at'   => '2026-12-05 08:00:00',
        ]);

        $this->buatLog([
            'no_rkm_medis' => 'RM-MPI-GAGAL',
            'status'       => 'failed',
            'created_at'   => '2026-12-05 09:00:00',
        ]);

        Livewire::actingAs($this->user)
            ->test(MasterPatientIndex::class)
            ->call('loadProperties')
            ->set('tglAwal', '2026-12-01')
            ->set('tglAkhir', '2026-12-31')
            ->set('status', 'failed')
            ->call('searchData')
            ->assertSee('RM-MPI-GAGAL')
            ->assertDontSee('RM-MPI-SUKSES');
    }

    public function test_pencarian_mempersempit_baris(): void
    {
        $this->beriIzin('rekam-medis.master-patient-index.read');

        $this->buatLog([
            'no_rkm_medis' => 'RM-MPI-CARI-A',
            'nama'         => 'Pasien Pertama',
            'status'       => 'success',
            'created_at'   => '2026-12-05 08:00:00',
        ]);

        $this->buatLog([
            'no_rkm_medis' => 'RM-MPI-CARI-B',
            'nama'         => 'Pasien Kedua',
            'status'       => 'success',
            'created_at'   => '2026-12-05 09:00:00',
        ]);

        Livewire::actingAs($this->user)
            ->test(MasterPatientIndex::class)
            ->call('loadProperties')
            ->set('tglAwal', '2026-12-01')
            ->set('tglAkhir', '2026-12-31')
            ->set('cari', 'RM-MPI-CARI-B')
            ->call('searchData')
            ->assertSee('RM-MPI-CARI-B')
            ->assertDontSee('RM-MPI-CARI-A');
    }

    public function test_banner_menandai_lingkungan_satu_sehat_aktif(): void
    {
        $this->beriIzin('rekam-medis.master-patient-index.read');

        config(['satusehat.environment' => 'production']);

        Livewire::actingAs($this->user)
            ->test(MasterPatientIndex::class)
            ->call('loadProperties')
            ->assertSee('Lingkungan Satu Sehat Aktif')
            ->assertSee('Production');
    }

    /**
     * @param  string[]  $izin
     */
    private function beriIzin(string ...$izin): void
    {
        foreach ($izin as $nama) {
            Permission::findOrCreate($nama);
        }

        $this->user->givePermissionTo($izin);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatLog(array $atribut): SatusehatPatientSubmission
    {
        return SatusehatPatientSubmission::query()->create(array_merge([
            'no_rkm_medis' => 'RM-MPI-UJI',
            'nama'         => 'Pasien Uji',
            'nik'          => '1234567890123456',
            'ihs_number'   => null,
            'status'       => 'success',
            'environment'  => 'development',
            'http_status'  => 201,
            'duration_ms'  => 100,
            'submitted_by' => '88888888',
        ], $atribut));
    }

    /**
     * @return array<string, mixed>
     */
    private function menuMasterPatientIndex($menu): array
    {
        $rekamMedis = $menu->firstWhere('name', 'Rekam Medis');

        return collect($rekamMedis['items'])->firstWhere('name', 'Master Patient Index');
    }
}
