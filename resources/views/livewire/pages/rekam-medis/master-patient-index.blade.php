<div wire:init="loadProperties">
    <x-flash />

    <x-callout :variant="$this->lingkungan === 'production' ? 'danger' : 'info'" class="mb-3">
        <x-slot name="title">Lingkungan Satu Sehat Aktif</x-slot>
        <x-slot name="content">Aplikasi terhubung ke lingkungan {{ ucfirst($this->lingkungan) }}.</x-slot>
    </x-callout>

    <x-card use-loading>
        <x-slot name="header">
            <x-row-col-flex>
                <x-filter.range-date />
            </x-row-col-flex>
            <x-row-col-flex class="mt-2">
                <x-filter.select-perpage />
                <x-filter.label class="ml-auto">Status</x-filter.label>
                <x-filter.select class="ml-3" model="status" :options="$this->pilihanStatus" />
            </x-row-col-flex>
            <x-row-col-flex class="mt-2">
                <x-filter.button-reset-filters class="ml-auto" />
                <x-filter.search class="ml-2" />
            </x-row-col-flex>
        </x-slot>
        <x-slot name="body">
            <x-table :sortColumns="$sortColumns" style="width: 150rem" sortable zebra hover sticky nowrap>
                <x-slot name="columns">
                    <x-table.th style="width: 20ch" name="created_at" title="Waktu" />
                    <x-table.th style="width: 14ch" name="no_rkm_medis" title="No. RM" />
                    <x-table.th style="width: 30ch" name="nama" title="Nama" />
                    <x-table.th style="width: 20ch" title="NIK" />
                    <x-table.th style="width: 20ch" name="ihs_number" title="No. IHS" />
                    <x-table.th style="width: 14ch" name="status" title="Status" />
                    <x-table.th style="width: 14ch" name="environment" title="Lingkungan" />
                    <x-table.th style="width: 12ch" name="http_status" title="HTTP Status" />
                    <x-table.th style="width: 12ch" name="duration_ms" title="Durasi" />
                    <x-table.th style="width: 16ch" name="submitted_by" title="Operator" />
                </x-slot>
                <x-slot name="body">
                    @forelse ($this->logPengajuan as $item)
                        <x-table.tr>
                            <x-table.td>{{ carbon($item->created_at)->format('d-m-Y H:i:s') }}</x-table.td>
                            <x-table.td>{{ $item->no_rkm_medis }}</x-table.td>
                            <x-table.td>{{ $item->nama }}</x-table.td>
                            <x-table.td>{{ $item->nik_ter_mask }}</x-table.td>
                            <x-table.td>{{ $item->ihs_number ?? '-' }}</x-table.td>
                            <x-table.td>
                                @switch($item->status)
                                    @case('success')
                                        <x-badge variant="success">{{ $item->status_label }}</x-badge>

                                        @break
                                    @case('failed')
                                        <x-badge variant="danger">{{ $item->status_label }}</x-badge>

                                        @break
                                    @case('duplicate')
                                        <x-badge variant="warning">{{ $item->status_label }}</x-badge>

                                        @break
                                    @default
                                        <x-badge variant="secondary">{{ $item->status_label }}</x-badge>
                                @endswitch
                            </x-table.td>
                            <x-table.td>
                                <x-badge :variant="$item->environment === 'production' ? 'warning' : 'info'">
                                    {{ $item->environment_label }}
                                </x-badge>
                            </x-table.td>
                            <x-table.td>{{ $item->http_status ?? '-' }}</x-table.td>
                            <x-table.td>{{ $item->duration_ms !== null ? $item->duration_ms . ' ms' : '-' }}</x-table.td>
                            <x-table.td>{{ $item->submitted_by ?? '-' }}</x-table.td>
                        </x-table.tr>
                    @empty
                        <x-table.tr-empty colspan="10" padding />
                    @endforelse
                </x-slot>
            </x-table>
        </x-slot>
        <x-slot name="footer">
            <x-paginator :data="$this->logPengajuan" />
        </x-slot>
    </x-card>
</div>
