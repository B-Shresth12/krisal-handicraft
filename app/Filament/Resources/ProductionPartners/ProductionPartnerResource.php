<?php

namespace App\Filament\Resources\ProductionPartners;

use App\Filament\Resources\ProductionPartners\Pages\CreateProductionPartner;
use App\Filament\Resources\ProductionPartners\Pages\EditProductionPartner;
use App\Filament\Resources\ProductionPartners\Pages\ListProductionPartners;
use App\Filament\Resources\ProductionPartners\Schemas\ProductionPartnerForm;
use App\Filament\Resources\ProductionPartners\Tables\ProductionPartnersTable;
use App\Models\ProductionPartner;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ProductionPartnerResource extends Resource
{
    protected static ?string $model = ProductionPartner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Partners';

    public static function form(Schema $schema): Schema
    {
        return ProductionPartnerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductionPartnersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductionPartners::route('/'),
            'create' => CreateProductionPartner::route('/create'),
            'edit' => EditProductionPartner::route('/{record}/edit'),
        ];
    }
}
