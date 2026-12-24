<?php

namespace App\Filament\Admin\Resources\Payments;

use App\Enums\PanelSection;
use App\Filament\Admin\Resources\Merchants\MerchantResource;
use App\Filament\Admin\Resources\Payments\Pages\ManagePayments;
use App\Models\Payment;
use App\Support\EmptyTable;
use App\Support\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Payment history. Payments are recorded from the shop's row or page.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Platform;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('app.admin_payments');
    }

    public static function getModelLabel(): string
    {
        return __('app.payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('app.admin_payments');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return EmptyTable::describe(self::listing($table), Heroicon::OutlinedBanknotes, __('app.no_payments'), __('app.payments_empty_help'))
            ->filters([
                SelectFilter::make('month')
                    ->label(__('app.month'))
                    ->options(fn (): array => self::months())
                    ->query(function (Builder $query, array $data): Builder {
                        if (! preg_match('/^\d{4}-\d{2}$/', (string) ($data['value'] ?? ''))) {
                            return $query;
                        }

                        $start = CarbonImmutable::parse($data['value'].'-01');

                        return $query
                            ->whereDate('paid_on', '>=', $start->toDateString())
                            ->whereDate('paid_on', '<', $start->addMonth()->toDateString());
                    }),
            ]);
    }

    /**
     * The list used here and on a shop's own page, where the shop's name would only repeat.
     */
    public static function listing(Table $table, bool $withShop = true): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['merchant', 'recordedBy']))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('paid_on')->orderByDesc('id'))
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('paid_on')
                    ->label(__('app.paid_on'))
                    ->isoDate()
                    ->extraCellAttributes($withShop ? [] : ['class' => 'phone-lead']),
                TextColumn::make('merchant.name')
                    ->label(__('app.shop'))
                    ->weight('semibold')
                    ->searchable()
                    ->url(fn (Payment $record): string => MerchantResource::getUrl('view', ['record' => $record->merchant_id]))
                    ->visible($withShop)
                    ->extraCellAttributes(['class' => 'phone-lead']),
                TextColumn::make('amount')
                    ->label(__('app.amount'))
                    ->formatStateUsing(fn (string $state): string => Money::format($state))
                    ->weight('semibold')
                    ->extraCellAttributes(['class' => 'phone-end'])
                    ->summarize(Sum::make()->label(__('app.total'))->formatStateUsing(fn (mixed $state): string => Money::format($state))),
                TextColumn::make('months')
                    ->label(__('app.duration'))
                    ->formatStateUsing(fn (int $state): string => trans_choice('app.months_count', $state, ['count' => $state])),
                TextColumn::make('reference')
                    ->label(__('app.reference'))
                    ->placeholder('—')
                    ->searchable()
                    ->description(fn (Payment $record): ?string => $record->note),
                TextColumn::make('recordedBy.name')
                    ->label(__('app.recorded_by'))
                    ->placeholder('—')
                    ->visibleFrom($withShop ? 'xl' : null),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->modalHeading(__('app.delete_payment'))
                    ->modalDescription(__('app.delete_payment_help'))
                    ->successNotificationTitle(__('app.payment_deleted')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateHeading(__('app.no_payments'));
    }

    /**
     * The last twelve months, newest first.
     *
     * @return array<string, string>
     */
    protected static function months(): array
    {
        $month = now(config('t3al.timezone'))->startOfMonth()->locale(app()->getLocale());

        return collect(range(0, 11))
            ->mapWithKeys(function (int $back) use ($month): array {
                $date = $month->copy()->subMonthsNoOverflow($back);

                return [$date->format('Y-m') => $date->isoFormat('MMMM YYYY')];
            })
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePayments::route('/'),
        ];
    }
}
