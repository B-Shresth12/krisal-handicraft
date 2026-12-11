<x-filament-panels::page>
    {{ $this->table }}

    <div style="margin-top: 2rem">
        @livewire(\App\Filament\Widgets\RecentStockMovements::class)
    </div>
</x-filament-panels::page>
