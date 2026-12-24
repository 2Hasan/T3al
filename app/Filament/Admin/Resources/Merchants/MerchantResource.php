<?php

namespace App\Filament\Admin\Resources\Merchants;

use App\Actions\RecordPayment;
use App\Enums\MerchantStatus;
use App\Enums\PanelSection;
use App\Filament\Admin\Resources\Merchants\Pages\ListMerchants;
use App\Filament\Admin\Resources\Merchants\Pages\ViewMerchant;
use App\Filament\Admin\Resources\Merchants\RelationManagers\PaymentsRelationManager;
use App\Filament\Concerns\FindsRecordsByNumber;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use App\Support\EmptyTable;
use App\Support\Money;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Component;
use UnitEnum;

/**
 * Every shop on the platform: plan, billing period and the actions staff need.
 */
class MerchantResource extends Resource
{
    use FindsRecordsByNumber;

    protected static ?string $model = Merchant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Platform;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('app.admin_shops');
    }

    public static function getModelLabel(): string
    {
        return __('app.shop');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.admin_shops');
    }

    public static function getNavigationBadge(): ?string
    {
        $endingSoon = Merchant::query()->endingWithin(Merchant::ENDING_SOON_DAYS)->count();

        return $endingSoon > 0 ? (string) $endingSoon : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('app.badge_ending_soon');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')
                ->label(__('app.shop_name'))
                ->required()
                ->maxLength(60)
                ->columnSpanFull(),
            Select::make('plan_id')
                ->label(__('app.plan'))
                ->relationship('plan', 'name')
                ->getOptionLabelFromRecordUsing(fn (Plan $record): string => $record->label())
                ->placeholder(__('app.no_plan'))
                ->helperText(__('app.shop_plan_help')),
            Select::make('status')
                ->label(__('app.status'))
                ->options(self::statusOptions())
                ->selectablePlaceholder(false)
                ->required()
                ->live(),
            self::lastDayField('trial_ends_at')
                ->label(__('app.trial_ends_at'))
                ->visible(fn (Get $get): bool => self::statusFrom($get('status')) === MerchantStatus::Trial)
                ->required(),
            self::lastDayField('paid_until')
                ->label(__('app.paid_until'))
                ->helperText(__('app.paid_until_help'))
                ->visible(fn (Get $get): bool => self::statusFrom($get('status')) === MerchantStatus::Active),
        ]);
    }

    /**
     * The last day of a shop's period. It is shown and chosen in the shop's own time, where
     * the day starts before it does on the server.
     */
    protected static function lastDayField(string $name): DatePicker
    {
        return DatePicker::make($name)
            ->native()
            ->formatStateUsing(fn (?Merchant $record): ?string => $record?->getAttribute($name)?->copy()->setTimezone($record->timezone)->toDateString())
            ->dehydrateStateUsing(fn (?string $state, Merchant $record): ?Carbon => blank($state) ? null : self::endOfDay($state, $record));
    }

    protected static function endOfDay(string $date, Merchant $shop): Carbon
    {
        return Carbon::parse($date, $shop->timezone)->endOfDay()->utc();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.admin.shop-overview'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return EmptyTable::describe($table, Heroicon::OutlinedBuildingStorefront, __('app.no_shops'), __('app.no_shops_help'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['plan', 'owners'])->withCount('branches'))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Merchant $record): string => self::getUrl('view', ['record' => $record]))
            ->searchPlaceholder(__('app.search_shops'))
            ->stackedOnMobile()
            ->columns([
                ViewColumn::make('name')
                    ->label(__('app.shop_name'))
                    ->view('filament.tables.shop')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $match) => $match
                        ->whereLike('name', '%'.$search.'%')
                        ->orWhereHas('owners', fn (Builder $owner) => $owner
                            ->whereLike('users.name', '%'.$search.'%')
                            ->orWhereLike('users.email', '%'.$search.'%'))))
                    ->extraCellAttributes(['class' => 'phone-lead']),
                TextColumn::make('monthly_amount')
                    ->label(__('app.section_billing'))
                    ->state(fn (Merchant $record): string => Money::format($record->monthlyAmount($record->branches_count)))
                    ->description(fn (Merchant $record): HtmlString => new HtmlString(sprintf(
                        '<bdi>%s</bdi> · %s',
                        e($record->plan?->label() ?? __('app.no_plan')),
                        e(trans_choice('app.branches_count', $record->branches_count, ['count' => $record->branches_count])),
                    )))
                    ->wrap()
                    ->extraCellAttributes(['class' => 'phone-half']),
                TextColumn::make('status')
                    ->label(__('app.status'))
                    ->badge()
                    ->formatStateUsing(fn (MerchantStatus $state): string => $state->label())
                    ->color(fn (MerchantStatus $state): string => self::statusColor($state))
                    ->extraCellAttributes(['class' => 'phone-end']),
                TextColumn::make('period_end')
                    ->label(__('app.period_ends'))
                    ->state(fn (Merchant $record): ?string => $record->periodEndLabel('D MMM YYYY'))
                    ->placeholder(__('app.no_end'))
                    ->description(fn (Merchant $record): ?string => self::daysLabel($record))
                    ->wrap()
                    ->extraCellAttributes(['class' => 'phone-half']),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('app.status'))
                    ->options(self::statusOptions()),
                SelectFilter::make('plan')
                    ->label(__('app.plan'))
                    ->relationship('plan', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Plan $record): string => $record->label()),
                Filter::make('ending_soon')
                    ->label(__('app.ending_soon'))
                    ->query(fn (Builder $query) => $query->endingWithin(Merchant::ENDING_SOON_DAYS)),
            ])
            ->recordActions([
                self::recordPaymentAction()->link()->extraAttributes(['class' => 'icon-on-tablets', 'title' => __('app.record_payment')]),
                ActionGroup::make([
                    self::extendTrialAction(),
                    self::activateAction(),
                    EditAction::make()->modalWidth('lg')->after(fn (Component $livewire) => self::announceChange($livewire)),
                    self::suspendAction(),
                ])->icon(Heroicon::OutlinedEllipsisVertical)->tooltip(__('app.more')),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PaymentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMerchants::route('/'),
            'view' => ViewMerchant::route('/{record}'),
        ];
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return collect(MerchantStatus::cases())
            ->mapWithKeys(fn (MerchantStatus $status) => [$status->value => $status->label()])
            ->all();
    }

    public static function statusColor(MerchantStatus $status): string
    {
        return match ($status) {
            MerchantStatus::Active => 'success',
            MerchantStatus::Trial => 'info',
            MerchantStatus::Suspended => 'danger',
        };
    }

    protected static function statusFrom(mixed $state): ?MerchantStatus
    {
        return $state instanceof MerchantStatus ? $state : MerchantStatus::tryFrom((string) $state);
    }

    public static function daysLabel(Merchant $record): ?string
    {
        $days = $record->daysLeft();

        return match (true) {
            $days === null => null,
            $days >= 0 => trans_choice('app.days_left', $days, ['count' => $days]),
            default => trans_choice('app.expired_days_ago', abs($days), ['count' => abs($days)]),
        };
    }

    /**
     * Records a bank transfer. The amount follows the number of months until the admin
     * types another one. A page that is not about one shop asks for the shop first.
     */
    public static function recordPaymentAction(): Action
    {
        return Action::make('recordPayment')
            ->label(__('app.record_payment'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->modalHeading(fn (?Merchant $record): string => $record === null ? __('app.record_payment') : __('app.record_payment_for', ['shop' => $record->name]))
            ->modalSubmitActionLabel(__('app.record_payment'))
            ->modalWidth('lg')
            ->schema([
                Select::make('merchant_id')
                    ->label(__('app.shop'))
                    ->options(fn (): array => self::shopOptions())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(self::fillAmount(...))
                    ->visible(fn (?Merchant $record): bool => $record === null),
                Radio::make('months')
                    ->label(__('app.months'))
                    ->options(collect([1, 3, 6, 12])->mapWithKeys(fn (int $months): array => [$months => trans_choice('app.months_count', $months, ['count' => $months])])->all())
                    ->default(1)
                    ->columns(['default' => 2, 'sm' => 4])
                    ->gridDirection(GridDirection::Row)
                    ->required()
                    ->live()
                    ->afterStateUpdated(self::fillAmount(...)),
                TextInput::make('amount')
                    ->label(__('app.amount'))
                    ->helperText(__('app.amount_help'))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->step('0.001')
                    ->suffix(__('app.currency'))
                    ->required(),
                DatePicker::make('paid_on')
                    ->label(__('app.paid_on'))
                    ->native()
                    ->maxDate(now()->addDay())
                    ->required(),
                TextInput::make('reference')->label(__('app.reference'))->maxLength(80),
                TextInput::make('note')->label(__('app.note'))->maxLength(255),
            ])
            ->fillForm(fn (?Merchant $record): array => [
                'months' => 1,
                'amount' => $record?->monthlyAmount(),
                'paid_on' => now(config('t3al.timezone'))->toDateString(),
            ])
            ->action(function (?Merchant $record, array $data, RecordPayment $recordPayment, Component $livewire): void {
                /** @var User $admin */
                $admin = Filament::auth()->user();
                $shop = $record ?? Merchant::query()->findOrFail($data['merchant_id']);

                $recordPayment->handle(
                    merchant: $shop,
                    months: (int) $data['months'],
                    amount: (string) $data['amount'],
                    paidOn: Carbon::parse($data['paid_on']),
                    reference: $data['reference'] ?? null,
                    note: $data['note'] ?? null,
                    recordedBy: $admin,
                );

                Notification::make()
                    ->title(__('app.payment_recorded', ['shop' => $shop->name]))
                    ->body(__('app.paid_until_now', ['date' => $shop->refresh()->periodEndLabel()]))
                    ->success()
                    ->send();

                self::announceChange($livewire);
            });
    }

    /**
     * A shop's payments and the number of shops ending soon are drawn by components of their
     * own, which would keep showing the old state until the next page load.
     */
    public static function announceChange(Component $livewire): void
    {
        $livewire->dispatch('shop-changed');
        $livewire->dispatch('refresh-sidebar');
    }

    protected static function fillAmount(Get $get, Set $set, ?Merchant $record): void
    {
        $shop = $record ?? Merchant::query()->find($get('merchant_id'));

        $set('amount', $shop === null ? null : number_format((float) $shop->monthlyAmount() * max(1, (int) $get('months')), 3, '.', ''));
    }

    /**
     * Two shops may have the same name, so the owner's name stands beside it.
     *
     * @return array<int, string>
     */
    protected static function shopOptions(): array
    {
        return Merchant::query()->with('owners')->orderBy('name')->get()
            ->mapWithKeys(fn (Merchant $shop): array => [$shop->id => collect([$shop->name, $shop->owners->first()?->name])->filter()->implode(' - ')])
            ->all();
    }

    public static function extendTrialAction(): Action
    {
        return Action::make('extendTrial')
            ->label(__('app.extend_trial'))
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            // A shop that has paid is past its trial; extending it would change nothing.
            ->visible(fn (Merchant $record): bool => $record->status === MerchantStatus::Trial
                || ($record->status === MerchantStatus::Suspended && $record->paid_until === null))
            ->modalHeading(__('app.extend_trial'))
            ->modalDescription(__('app.extend_trial_help'))
            ->modalSubmitActionLabel(__('app.extend_trial'))
            ->modalWidth('md')
            ->schema([
                TextInput::make('days')
                    ->label(__('app.days'))
                    ->numeric()
                    ->integer()
                    ->default(14)
                    ->minValue(1)
                    ->maxValue(90)
                    ->required(),
            ])
            ->action(function (Merchant $record, array $data, Component $livewire): void {
                $start = $record->trial_ends_at?->isFuture() ? $record->trial_ends_at : now();

                $record->update([
                    'trial_ends_at' => $start->copy()->addDays((int) $data['days']),
                    'status' => MerchantStatus::Trial,
                ]);

                Notification::make()
                    ->title(__('app.trial_extended', ['shop' => $record->name]))
                    ->body(self::daysLabel($record))
                    ->success()
                    ->send();

                self::announceChange($livewire);
            });
    }

    public static function suspendAction(): Action
    {
        return Action::make('suspend')
            ->label(__('app.suspend'))
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (Merchant $record): string => __('app.suspend_heading', ['shop' => $record->name]))
            ->modalDescription(__('app.suspend_help'))
            ->modalSubmitActionLabel(__('app.suspend'))
            ->visible(fn (Merchant $record): bool => $record->status !== MerchantStatus::Suspended)
            ->action(function (Merchant $record, Component $livewire): void {
                $record->update(['status' => MerchantStatus::Suspended]);

                Notification::make()->title(__('app.shop_suspended', ['shop' => $record->name]))->success()->send();

                self::announceChange($livewire);
            });
    }

    /**
     * Opens a suspended shop again until a chosen day. Without a day, a shop whose period
     * has ended would stop again the same night.
     */
    public static function activateAction(): Action
    {
        return Action::make('activate')
            ->label(__('app.activate'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('gray')
            ->visible(fn (Merchant $record): bool => $record->status === MerchantStatus::Suspended)
            ->modalHeading(fn (Merchant $record): string => __('app.activate_heading', ['shop' => $record->name]))
            ->modalDescription(__('app.activate_help'))
            ->modalSubmitActionLabel(__('app.activate'))
            ->modalWidth('md')
            ->schema([
                DatePicker::make('paid_until')
                    ->label(__('app.active_until'))
                    ->native()
                    ->required()
                    ->after('today'),
            ])
            ->fillForm(fn (Merchant $record): array => [
                'paid_until' => ($record->paid_until?->isFuture() ? $record->paid_until->copy() : now()->addMonthNoOverflow())
                    ->setTimezone($record->timezone)
                    ->toDateString(),
            ])
            ->action(function (Merchant $record, array $data, Component $livewire): void {
                $record->update([
                    'status' => MerchantStatus::Active,
                    'paid_until' => self::endOfDay($data['paid_until'], $record),
                ]);

                Notification::make()->title(__('app.shop_activated', ['shop' => $record->name]))->success()->send();

                self::announceChange($livewire);
            });
    }
}
