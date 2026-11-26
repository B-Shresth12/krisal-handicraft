<?php

namespace App\Filament\Support;

use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;

class TableDefaults
{
    /**
     * Apply the shared admin table conventions: deferred loading, consistent
     * pagination, a search hint, collapsible filters above the content,
     * striped rows and a helpful empty state.
     *
     * @param  array<int, mixed>  $emptyActions
     */
    public static function apply(
        Table $table,
        string $searchPlaceholder,
        string $emptyHeading,
        ?string $emptyDescription = null,
        array $emptyActions = [],
    ): Table {
        $table = $table
            ->deferLoading()
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->searchPlaceholder($searchPlaceholder)
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->striped()
            ->emptyStateHeading($emptyHeading);

        if (filled($emptyDescription)) {
            $table->emptyStateDescription($emptyDescription);
        }

        if ($emptyActions !== []) {
            $table->emptyStateActions($emptyActions);
        }

        return $table;
    }
}
