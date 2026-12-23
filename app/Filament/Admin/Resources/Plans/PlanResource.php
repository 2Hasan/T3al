<?php

namespace App\Filament\Admin\Resources\Plans;

use App\Enums\PanelSection;
use App\Filament\Admin\Resources\Plans\Pages\ManagePlans;
use App\Models\Plan;
use App\Support\PlanFeatures;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Plans are bundles of features with a price per branch per month. The owner
 * creates them here; shops are assigned to one of them.
 */
class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Platform;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('app.admin_plans');
    }

    public static function getModelLabel(): string
    {
        return __('app.plan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.admin_plans');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')
                ->label(__('app.plan_name'))
                ->required()
                ->maxLength(60),
            TextInput::make('name_en')
                ->label(__('app.plan_name_en'))
                ->helperText(__('app.plan_name_en_help'))
                ->maxLength(60),
            TextInput::make('price_per_branch')
                ->label(__('app.price_per_branch'))
                ->helperText(__('app.price_per_branch_help'))
                ->numeric()
                ->minValue(0)
                ->maxValue(9999)
                ->step('0.001')
                ->suffix(__('app.currency'))
                ->required(),
            CheckboxList::make('features')
                ->label(__('app.plan_features'))
                ->helperText(__('app.plan_features_help'))
                ->options(PlanFeatures::options())
                ->descriptions(PlanFeatures::descriptions())
                // Plans saved before a feature was retired can still hold its old key.
                // Keep only the keys the form offers, so the form does not fail validation.
                ->afterStateHydrated(function (CheckboxList $component, mixed $state): void {
                    $component->state(array_values(array_intersect((array) $state, array_keys(PlanFeatures::options()))));
                })
                ->columns(['default' => 1, 'sm' => 2])
                ->columnSpanFull()
                ->required()
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (PlanFeatures::lackLoyaltyCards((array) $value)) {
                        $fail(__('app.plan_features_need_cards'));
                    }
                }),
            Toggle::make('is_active')
                ->label(__('app.plan_offered'))
                ->helperText(__('app.plan_offered_help'))
                ->default(true),
            TextInput::make('sort_order')
                ->label(__('app.sort_order'))
                ->helperText(__('app.sort_order_help'))
                ->numeric()
                ->integer()
                ->minValue(0)
                ->maxValue(1000)
                ->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('merchants'))
            ->defaultSort('sort_order')
            ->contentGrid(fn (): array => ['md' => 2, 'xl' => Plan::query()->count() === 2 ? 2 : 3])
            ->paginated(false)
            ->columns([
                Stack::make([
                    ViewColumn::make('name')->view('filament.tables.plan'),
                ]),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('2xl'),
                DeleteAction::make()
                    ->modalDescription(__('app.delete_plan_help'))
                    // Shops on a deleted plan would lose every feature at once.
                    ->visible(fn (Plan $record): bool => (int) $record->merchants_count === 0),
            ])
            ->emptyStateIcon(Heroicon::OutlinedRectangleStack)
            ->emptyStateHeading(__('app.no_plans'))
            ->emptyStateDescription(__('app.no_plans_help'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePlans::route('/'),
        ];
    }
}
