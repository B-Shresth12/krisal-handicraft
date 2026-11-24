<?php

namespace App\Filament\Resources\ProductionPartners\Pages;

use App\Filament\Resources\ProductionPartners\ProductionPartnerResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProductionPartner extends EditRecord
{
    protected static string $resource = ProductionPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
