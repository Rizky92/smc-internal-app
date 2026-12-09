<?php

namespace App\Livewire\Pages\RekamMedis;

use App\Livewire\Concerns\DeferredLoading;
use App\Livewire\Concerns\Filterable;
use App\Livewire\Concerns\FlashComponent;
use App\Livewire\Concerns\LiveTable;
use App\Livewire\Concerns\MenuTracker;
use App\Models\RekamMedis\SatusehatPatientSubmission;
use App\View\Components\BaseLayout;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\View\View;
use Livewire\Component;

class MasterPatientIndex extends Component
{
    use DeferredLoading;
    use Filterable;
    use FlashComponent;
    use LiveTable;
    use MenuTracker;

    /** @var string */
    public $tglAwal;

    /** @var string */
    public $tglAkhir;

    /** @var string */
    public $status;

    protected function queryString(): array
    {
        return [
            'status'   => ['except' => 'semua'],
            'tglAwal'  => ['except' => now()->startOfMonth()->toDateString(), 'as' => 'tgl_awal'],
            'tglAkhir' => ['except' => now()->endOfMonth()->toDateString(), 'as' => 'tgl_akhir'],
        ];
    }

    public function mount(): void
    {
        $this->defaultValues();
    }

    /**
     * @return Paginator|array<empty, empty>
     */
    public function getLogPengajuanProperty()
    {
        return $this->isDeferred ? [] : SatusehatPatientSubmission::query()
            ->logPengajuan($this->tglAwal, $this->tglAkhir, $this->status)
            ->search($this->cari)
            ->sortWithColumns($this->sortColumns, ['created_at' => 'desc'])
            ->paginate($this->perpage);
    }

    /**
     * @return array<string, string>
     */
    public function getPilihanStatusProperty(): array
    {
        return ['semua' => 'Semua Status'] + SatusehatPatientSubmission::STATUSES;
    }

    public function getLingkunganProperty(): string
    {
        return config('satusehat.environment', 'development');
    }

    public function render(): View
    {
        return view('livewire.pages.rekam-medis.master-patient-index')
            ->layout(BaseLayout::class, ['title' => 'Master Patient Index']);
    }

    protected function defaultValues(): void
    {
        $this->tglAwal = now()->startOfMonth()->toDateString();
        $this->tglAkhir = now()->endOfMonth()->toDateString();
        $this->status = 'semua';
    }
}
