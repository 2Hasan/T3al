<?php

namespace App\Support;

use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * What a list says when it has no rows: that nothing was added yet, or that nothing matches
 * the search and the filters.
 */
class EmptyTable
{
    public static function describe(Table $table, Heroicon $icon, string $heading, ?string $description = null): Table
    {
        $isNarrowed = fn (Table $table): bool => $table->hasSearch() || $table->isFiltered();

        return $table
            ->emptyStateIcon(fn (Table $table): Heroicon => $isNarrowed($table) ? Heroicon::OutlinedMagnifyingGlass : $icon)
            ->emptyStateHeading(fn (Table $table): string => $isNarrowed($table) ? __('app.no_results') : $heading)
            ->emptyStateDescription(fn (Table $table): ?string => $isNarrowed($table) ? __('app.no_results_help') : $description);
    }
}
