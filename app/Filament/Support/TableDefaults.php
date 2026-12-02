<?php

namespace App\Filament\Support;

use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;

class TableDefaults
{
    /**
     * Apply the shared admin table conventions: deferred loading, consistent
     * pagination, a search hint, collapsible filters above the content,
     * striped rows and an empty state that tells "nothing yet" apart
     * from "nothing matches".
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
            ->emptyStateHeading(fn (Table $table): string => self::isNarrowed($table) ? 'No matching results' : $emptyHeading)
            ->emptyStateDescription(fn (Table $table): ?string => self::isNarrowed($table)
                ? 'Try a different search or clear the filters.'
                : $emptyDescription);

        if ($emptyActions !== []) {
            $table->emptyStateActions($emptyActions);
        }

        return $table;
    }

    private static function isNarrowed(Table $table): bool
    {
        return $table->getLivewire()->hasTableSearch() || $table->isFiltered();
    }
}
