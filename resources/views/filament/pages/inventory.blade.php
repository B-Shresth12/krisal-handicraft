<x-filament-panels::page>
    {{ $this->table }}

    <div class="mt-8">
        @livewire(\App\Filament\Widgets\RecentStockMovements::class)
    </div>
</x-filament-panels::page>
