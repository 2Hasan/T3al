<?php

namespace App\Filament\Resources\LoyaltyPrograms;

use App\Enums\PanelSection;
use App\Filament\Concerns\FindsRecordsByNumber;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\LoyaltyPrograms\Pages\CreateLoyaltyProgram;
use App\Filament\Resources\LoyaltyPrograms\Pages\EditLoyaltyProgram;
use App\Filament\Resources\LoyaltyPrograms\Pages\ManageLoyaltyPrograms;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Support\CardPalette;
use App\Support\StampIcon;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The shop's card designs. One of them is given to new customers; the others stay for the
 * customers who already collect on them.
 */
class LoyaltyProgramResource extends Resource
{
    use FindsRecordsByNumber;
    use InteractsWithShop;

    public const MIN_STAMPS = 2;

    public const MAX_STAMPS = 30;

    public const MAX_NAME_LENGTH = 60;

    protected static ?string $model = LoyaltyProgram::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Customers;

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return static::shopHas('loyalty_cards') && static::isOwner();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getModelLabel(): string
    {
        return __('app.loyalty_card');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.loyalty_cards');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'md' => 2, 'xl' => 5])->schema([
                Group::make([
                    Section::make(__('app.card_details'))
                        ->columns(['default' => 1, 'sm' => 2, 'md' => 1, 'xl' => 2])
                        ->schema([
                            TextInput::make('reward_label')
                                ->label(__('app.reward'))
                                ->placeholder(__('app.free_coffee'))
                                ->helperText(__('app.reward_help'))
                                ->required()
                                ->maxLength(40)
                                ->live(debounce: 300),
                            TextInput::make('stamps_required')
                                ->label(__('app.stamps_required_label'))
                                ->numeric()
                                ->integer()
                                ->minValue(self::MIN_STAMPS)
                                ->maxValue(self::MAX_STAMPS)
                                ->default(10)
                                ->required()
                                ->disabledOn('edit')
                                ->live(debounce: 300)
                                ->helperText(fn (string $operation): string => $operation === 'edit'
                                    ? __('app.stamps_required_locked')
                                    : __('app.stamps_required_helper')),
                            TextInput::make('name')
                                ->label(__('app.card_name'))
                                ->placeholder(__('app.coffee_card'))
                                ->required()
                                ->maxLength(self::MAX_NAME_LENGTH)
                                ->live(debounce: 300)
                                ->columnSpanFull(),
                            Toggle::make('is_active')
                                ->label(__('app.give_to_new_customers'))
                                ->helperText(__('app.give_to_new_customers_help'))
                                ->default(true)
                                ->hiddenOn('edit')
                                ->columnSpanFull(),
                        ]),
                    Section::make(__('app.card_look'))
                        ->schema([
                            ViewField::make('palette')
                                ->label(__('app.colors'))
                                ->view('filament.forms.palette-picker')
                                ->default(CardPalette::DEFAULT)
                                ->dehydrated(false)
                                ->live()
                                ->afterStateHydrated(function (ViewField $component, Get $get): void {
                                    if (filled($get('background_color'))) {
                                        $component->state(self::matchingPalette($get));
                                    }
                                })
                                ->afterStateUpdated(function (?string $state, Set $set): void {
                                    $colours = CardPalette::all()[$state] ?? null;

                                    if ($colours !== null) {
                                        $set('background_color', $colours['background']);
                                        $set('foreground_color', $colours['foreground']);
                                        $set('label_color', $colours['label']);
                                    }
                                }),
                            ViewField::make('stamp_icon')
                                ->label(__('app.stamp_icon'))
                                ->view('filament.forms.stamp-icon-picker')
                                ->default(StampIcon::DEFAULT)
                                ->in(StampIcon::keys())
                                ->required()
                                ->live(),
                            Section::make(__('app.own_colors'))
                                ->description(__('app.own_colors_help'))
                                ->collapsible()
                                ->collapsed()
                                ->contained(false)
                                ->columns(['default' => 1, 'sm' => 3])
                                ->schema([
                                    self::colour('background_color', __('app.background'), 'background'),
                                    self::colour('foreground_color', __('app.stamp_color'), 'foreground'),
                                    self::colour('label_color', __('app.small_text_color'), 'label'),
                                ]),
                        ]),
                    Section::make(__('app.card_terms_section'))
                        ->schema([
                            Textarea::make('terms')
                                ->label(__('app.terms_optional'))
                                ->placeholder(__('app.terms_placeholder'))
                                ->rows(3)
                                ->maxLength(500),
                        ]),
                ])->columnSpan(['default' => 1, 'xl' => 3])->columnOrder(['default' => 2, 'md' => 1]),
                View::make('filament.forms.card-preview')
                    ->viewData(fn (Get $get): array => ['preview' => self::previewData($get)])
                    ->columnSpan(['default' => 1, 'xl' => 2])
                    ->columnOrder(['default' => 1, 'md' => 2]),
            ]),
        ]);
    }

    protected static function colour(string $name, string $label, string $part): ColorPicker
    {
        return ColorPicker::make($name)
            ->label($label)
            ->default(CardPalette::all()[CardPalette::DEFAULT][$part])
            ->required()
            ->regex('/^#[0-9a-fA-F]{6}$/')
            ->live(debounce: 300)
            ->extraInputAttributes(['dir' => 'ltr'])
            ->afterStateUpdated(fn (Get $get, Set $set) => $set('palette', self::matchingPalette($get)));
    }

    protected static function matchingPalette(Get $get): ?string
    {
        return CardPalette::match($get('background_color'), $get('foreground_color'), $get('label_color'));
    }

    /**
     * The values the preview draws with. Colours are checked as hex so the preview can never
     * inject anything into the page; invalid input falls back to the default palette.
     *
     * @return array{shop: string, logo: ?string, program: string, reward: string, required: int, background: string, foreground: string, label: string, icon: string}
     */
    public static function previewData(callable $get): array
    {
        $default = CardPalette::all()[CardPalette::DEFAULT];
        $hex = fn (mixed $value, string $fallback): string => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)
            ? strtoupper($value)
            : $fallback;
        $shop = Filament::getTenant();

        return [
            'shop' => $shop instanceof Merchant ? $shop->name : __('app.shop'),
            'logo' => $shop instanceof Merchant ? $shop->logoUrl() : null,
            'program' => (string) ($get('name') ?: __('app.card_name')),
            'reward' => (string) ($get('reward_label') ?: __('app.reward')),
            'required' => max(self::MIN_STAMPS, min(self::MAX_STAMPS, (int) ($get('stamps_required') ?: 10))),
            'background' => $hex($get('background_color'), $default['background']),
            'foreground' => $hex($get('foreground_color'), $default['foreground']),
            'label' => $hex($get('label_color'), $default['label']),
            'icon' => StampIcon::valid($get('stamp_icon')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLoyaltyPrograms::route('/'),
            'create' => CreateLoyaltyProgram::route('/create'),
            'edit' => EditLoyaltyProgram::route('/{record}/edit'),
        ];
    }
}
