<?php

namespace App\Filament\Resources\ProductionPartners\Pages;

use App\Filament\Resources\ProductionPartners\ProductionPartnerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProductionPartners extends ListRecords
{
    protected static string $resource = ProductionPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
