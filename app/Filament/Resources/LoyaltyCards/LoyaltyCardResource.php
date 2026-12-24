<?php

namespace App\Filament\Resources\LoyaltyCards;

use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\LoyaltyCards\Pages\ManageLoyaltyCards;
use App\Filament\Resources\LoyaltyCards\Pages\ViewLoyaltyCard;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\Merchant;
use App\Support\BahrainPhone;
use App\Support\Birthday;
use App\Support\Digits;
use App\Support\EmptyTable;
use App\Support\SupportContact;
use App\Support\TimeAgo;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * The shop's customers, for the owner. Customers are registered at the till, so there is no
 * "create" here. The list holds names and phone numbers, so cashiers do not see it: they
 * find one customer at a time on the scan page.
 */
class LoyaltyCardResource extends Resource
{
    use InteractsWithShop;

    protected static ?string $model = LoyaltyCard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Customers;

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return static::shopHas('loyalty_cards') && static::isOwner();
    }

    public static function getModelLabel(): string
    {
        return __('app.customer_singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.customers');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * Phone numbers are left-to-right text; isolating them stops the RTL layout from moving the "+".
     */
    public static function phoneHtml(string $storedPhone): HtmlString
    {
        return new HtmlString('<bdi dir="ltr">'.e(BahrainPhone::format($storedPhone)).'</bdi>');
    }

    /**
     * The details the owner can correct. The phone number is the customer's identity at the
     * till, so it must stay unique in the shop.
     *
     * @return array<int, TextInput|FusedGroup>
     */
    public static function customerFields(Customer $customer): array
    {
        return [
            TextInput::make('name')
                ->label(__('app.customer_name'))
                ->required()
                ->maxLength(60),
            TextInput::make('phone')
                ->label(__('app.phone_number'))
                ->tel()
                ->required()
                ->maxLength(20)
                ->extraInputAttributes(['dir' => 'ltr'])
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($customer): void {
                    if (! BahrainPhone::isValid((string) $value)) {
                        $fail(__('app.invalid_phone'));

                        return;
                    }

                    $taken = Customer::query()
                        ->where('merchant_id', $customer->merchant_id)
                        ->where('phone', BahrainPhone::normalize((string) $value))
                        ->whereKeyNot($customer->id)
                        ->exists();

                    if ($taken) {
                        $fail(__('app.phone_taken'));
                    }
                }),
            self::birthdayField($customer->merchant),
        ];
    }

    /**
     * Asked only in a shop whose plan has offers, because only the birthday gift uses it.
     */
    public static function birthdayField(Merchant $shop): FusedGroup
    {
        return FusedGroup::make([
            Select::make('birth_day')
                ->label(__('app.day'))
                ->placeholder(__('app.day'))
                ->options(array_combine(range(1, 31), range(1, 31)))
                ->requiredWith('birth_month')
                ->validationMessages(['required_with' => __('app.birthday_incomplete')])
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $day, Closure $fail) use ($get): void {
                    if (filled($day) && filled($get('birth_month')) && ! Birthday::exists((int) $day, (int) $get('birth_month'))) {
                        $fail(__('app.birthday_invalid'));
                    }
                }),
            Select::make('birth_month')
                ->label(__('app.month'))
                ->placeholder(__('app.month'))
                ->options(Birthday::months())
                ->requiredWith('birth_day')
                ->validationMessages(['required_with' => __('app.birthday_incomplete')]),
        ])
            ->label(__('app.birthday_optional'))
            ->helperText(__('app.birthday_help'))
            ->columns(['default' => 2])
            ->visible($shop->hasFeature('smart_offers'));
    }

    public static function table(Table $table): Table
    {
        return EmptyTable::describe($table, Heroicon::OutlinedUsers, __('app.no_customers'), __('app.no_customers_help'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'loyaltyProgram']))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw('last_visit_at is null')->orderByDesc('last_visit_at')->orderByDesc('id'))
            ->recordUrl(fn (LoyaltyCard $record): string => static::getUrl('view', ['record' => $record]))
            ->searchPlaceholder(__('app.search_customers'))
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('customer.name')
                    ->label(__('app.customer'))
                    ->weight('semibold')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('customer', function (Builder $customer) use ($search): void {
                        $digits = Digits::only($search);

                        $customer->where(fn (Builder $match) => $match
                            ->whereLike('name', '%'.$search.'%')
                            ->when($digits !== '', fn (Builder $match) => $match->orWhere('phone', 'like', '%'.$digits.'%')));
                    }))
                    ->description(fn (LoyaltyCard $record): HtmlString => static::phoneHtml($record->customer->phone))
                    ->extraCellAttributes(['class' => 'phone-lead']),
                ViewColumn::make('stamps')
                    ->label(__('app.stamps'))
                    ->view('filament.tables.stamps-progress')
                    ->extraCellAttributes(['class' => 'phone-wide']),
                TextColumn::make('rewards_available')
                    ->label(__('app.rewards_available'))
                    ->state(fn (LoyaltyCard $record): ?int => $record->rewards_available ?: null)
                    ->placeholder('—')
                    ->disabledClick(fn (LoyaltyCard $record): bool => $record->rewards_available < 1)
                    ->badge()
                    ->icon(Heroicon::Gift)
                    ->color('warning')
                    ->sortable()
                    ->extraCellAttributes(['class' => 'phone-end']),
                TextColumn::make('lifetime_stamps')
                    ->label(__('app.lifetime_stamps'))
                    ->numeric()
                    ->sortable()
                    ->visibleFrom('xl'),
                TextColumn::make('last_visit_at')
                    ->label(__('app.last_visit'))
                    ->formatStateUsing(fn (CarbonInterface $state): string => TimeAgo::label($state))
                    ->sortable()
                    ->placeholder(__('app.never_visited'))
                    ->extraCellAttributes(['class' => 'phone-half']),
                TextColumn::make('created_at')
                    ->label(__('app.joined'))
                    ->isoDate(timezone: fn (): string => static::shop()->timezone)
                    ->sortable()
                    ->visibleFrom('xl'),
            ])
            ->filters([
                Filter::make('has_reward')
                    ->label(__('app.has_reward'))
                    ->query(fn (Builder $query) => $query->where('rewards_available', '>', 0)),
                Filter::make('inactive')
                    ->label(__('app.not_visited_30'))
                    ->query(fn (Builder $query) => $query->where('last_visit_at', '<', now()->subDays(30))),
            ])
            ->recordActions([
                Action::make('whatsapp')
                    ->label(__('app.whatsapp'))
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color('primary')
                    ->url(fn (LoyaltyCard $record): string => static::whatsappUrl($record), shouldOpenInNewTab: true),
            ]);
    }

    /**
     * A ready message that fits the customer: a waiting reward, a long absence, or the card link.
     */
    public static function whatsappUrl(LoyaltyCard $card): string
    {
        $values = [
            'name' => $card->customer->name,
            'shop' => static::shop()->name,
            'reward' => $card->loyaltyProgram->reward_label,
            'url' => route('cards.show', $card),
        ];

        $message = match (true) {
            $card->rewards_available > 0 => __('app.whatsapp_reward_waiting', $values),
            $card->last_visit_at !== null && $card->last_visit_at->lt(now()->subDays(30)) => __('app.whatsapp_we_miss_you', $values),
            default => __('app.customer_whatsapp', $values),
        };

        return SupportContact::whatsapp($card->customer->phone, $message);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLoyaltyCards::route('/'),
            'view' => ViewLoyaltyCard::route('/{record}'),
        ];
    }
}
