<?php

namespace App\Filament\Resources\Offers;

use App\Enums\OfferType;
use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\Offers\Pages\ManageOffers;
use App\Models\Offer;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Smart offers the shop owner turns on. They apply automatically at the till, and the
 * customer sees them on the card page. Available on plans that include smart_offers.
 */
class OfferResource extends Resource
{
    use InteractsWithShop;

    protected static ?string $model = Offer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Customers;

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return static::shopHas('smart_offers') && static::isOwner();
    }

    public static function getNavigationLabel(): string
    {
        return __('app.smart_offers');
    }

    public static function getModelLabel(): string
    {
        return __('app.offer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.smart_offers');
    }

    public static function form(Schema $schema): Schema
    {
        $isType = fn (OfferType ...$types): \Closure => fn (Get $get): bool => in_array(self::typeFrom($get('type')), $types, true);

        return $schema->columns(1)->components([
            Radio::make('type')
                ->label(__('app.offer_type'))
                ->options(collect(OfferType::cases())->mapWithKeys(fn (OfferType $type): array => [$type->value => $type->label()])->all())
                ->descriptions(collect(OfferType::cases())->mapWithKeys(fn (OfferType $type): array => [$type->value => __('app.offer_type_'.$type->value.'_help')])->all())
                ->gridDirection(GridDirection::Row)
                ->columns(['default' => 1, 'sm' => 3])
                ->default(OfferType::Multiplier->value)
                ->required()
                ->live()
                // The name follows the type until the owner writes their own.
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                    $isStillDefault = collect(OfferType::cases())->contains(fn (OfferType $type): bool => $type->label() === $get('name'));

                    if (blank($get('name')) || $isStillDefault) {
                        $set('name', self::typeFrom($state)?->label());
                    }
                }),
            Select::make('multiplier')
                ->label(__('app.offer_multiplier'))
                ->options([2 => __('app.multiplier_2'), 3 => __('app.multiplier_3'), 4 => __('app.multiplier_4')])
                ->default(2)
                ->selectablePlaceholder(false)
                ->required()
                ->live()
                ->visible($isType(OfferType::Multiplier)),
            CheckboxList::make('weekdays')
                ->label(__('app.offer_weekdays'))
                ->helperText(__('app.offer_weekdays_help'))
                ->options(self::weekdayOptions())
                ->columns(['default' => 2, 'sm' => 4])
                ->gridDirection(GridDirection::Row)
                ->live()
                ->visible($isType(OfferType::Multiplier)),
            TextInput::make('inactive_days')
                ->label(__('app.offer_inactive_days'))
                ->suffix(__('app.days_unit'))
                ->numeric()
                ->integer()
                ->minValue(7)
                ->maxValue(365)
                ->default(30)
                ->required()
                ->live(debounce: 400)
                ->visible($isType(OfferType::WinBack)),
            TextInput::make('bonus_stamps')
                ->label(__('app.offer_bonus_stamps'))
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(5)
                ->default(1)
                ->required()
                ->live(debounce: 400)
                ->visible($isType(OfferType::WinBack, OfferType::Birthday)),
            TextInput::make('name')
                ->label(__('app.offer_name'))
                ->helperText(__('app.offer_name_help'))
                ->default(OfferType::Multiplier->label())
                ->required()
                ->maxLength(60),
            View::make('filament.forms.offer-summary')
                ->viewData(fn (Get $get): array => ['summary' => self::draft($get)?->summary()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('is_active')->orderByDesc('id'))
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->paginated(false)
            ->columns([
                Stack::make([
                    ViewColumn::make('name')->view('filament.tables.offer-card'),
                ]),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (Offer $record): string => $record->is_active ? __('app.pause') : __('app.resume'))
                    ->icon(fn (Offer $record): Heroicon => $record->is_active ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedPlayCircle)
                    ->color(fn (Offer $record): string => $record->is_active ? 'gray' : 'primary')
                    ->action(function (Offer $record): void {
                        abort_unless(static::canAccess(), 403);

                        $record->update(['is_active' => ! $record->is_active]);
                    }),
                EditAction::make()->modalWidth('xl')->modalHeading(__('app.edit_offer')),
                DeleteAction::make()
                    ->modalHeading(__('app.delete_offer'))
                    ->modalDescription(__('app.delete_offer_help')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedSparkles)
            ->emptyStateHeading(__('app.no_offers'))
            ->emptyStateDescription(__('app.no_offers_help'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOffers::route('/'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function weekdayOptions(): array
    {
        // Keys match Carbon's dayOfWeek: 0 = Sunday.
        $sunday = now()->startOfWeek(CarbonInterface::SUNDAY)->locale(app()->getLocale());

        return collect(range(0, 6))
            ->mapWithKeys(fn (int $day): array => [$day => $sunday->copy()->addDays($day)->isoFormat('dddd')])
            ->all();
    }

    protected static function typeFrom(mixed $state): ?OfferType
    {
        return $state instanceof OfferType ? $state : OfferType::tryFrom((string) $state);
    }

    /**
     * The offer as typed so far, used only to show what it will do in one sentence.
     */
    protected static function draft(Get $get): ?Offer
    {
        $type = self::typeFrom($get('type'));

        return $type === null ? null : new Offer([
            'type' => $type,
            'multiplier' => (int) ($get('multiplier') ?: 2),
            'weekdays' => array_values((array) $get('weekdays')),
            'inactive_days' => (int) ($get('inactive_days') ?: 30),
            'bonus_stamps' => max(1, (int) $get('bonus_stamps')),
        ]);
    }
}
