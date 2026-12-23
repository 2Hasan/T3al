<?php

namespace App\Filament\Pages;

use App\Actions\ReverseCardActivity;
use App\Enums\CardActivityType;
use App\Enums\PanelSection;
use App\Exceptions\ActivityCannotBeReversed;
use App\Filament\Concerns\InteractsWithShop;
use App\Filament\Resources\LoyaltyCards\LoyaltyCardResource;
use App\Models\CardActivity;
use App\Support\EmptyTable;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Every stamp and reward, with the name of the person who did it. This is where the owner
 * checks the till and corrects a mistake, so undone operations stay in the list.
 */
class ActivityLog extends Page implements HasTable
{
    use InteractsWithShop;
    use InteractsWithTable;

    protected string $view = 'filament.pages.activity-log';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Shop;

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return static::shopHas('loyalty_cards') && static::isOwner();
    }

    public static function getNavigationLabel(): string
    {
        return __('app.activity_log');
    }

    public function getTitle(): string
    {
        return __('app.activity_log');
    }

    public function getSubheading(): string
    {
        return __('app.activity_log_subtitle');
    }

    public function table(Table $table): Table
    {
        $timezone = static::shop()->timezone;

        return EmptyTable::describe($table, Heroicon::OutlinedClock, __('app.no_activity'), __('app.no_activity_help'))
            ->query(fn (): Builder => $this->operations())
            ->defaultSort('id', 'desc')
            ->stackedOnMobile()
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100])
            ->columns([
                ViewColumn::make('type')
                    ->label(__('app.operation'))
                    ->view('filament.tables.activity')
                    ->extraCellAttributes(['class' => 'phone-lead phone-half']),
                TextColumn::make('loyaltyCard.customer.name')
                    ->label(__('app.customer'))
                    ->url(fn (CardActivity $record): string => LoyaltyCardResource::getUrl('view', ['record' => $record->loyaltyCard])),
                TextColumn::make('user.name')
                    ->label(__('app.team_member'))
                    ->placeholder(__('app.former_member')),
                TextColumn::make('created_at')
                    ->label(__('app.time'))
                    ->formatStateUsing(fn (CarbonInterface $state): string => $state
                        ->copy()
                        ->setTimezone($timezone)
                        ->locale(app()->getLocale())
                        ->isoFormat($state->isSameYear(now()) ? __('app.date_time_format_this_year') : __('app.date_time_format')))
                    ->description(fn (CardActivity $record): ?string => $record->isReversed()
                        ? __('app.undone_by', ['name' => $record->reversedBy?->name ?? __('app.former_member')])
                        : null)
                    ->extraCellAttributes(['class' => 'phone-end phone-half']),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->label(__('app.team_member'))
                    ->options(fn (): array => static::shop()->users()->pluck('name', 'users.id')->all()),
                SelectFilter::make('type')
                    ->label(__('app.operation'))
                    ->options([
                        CardActivityType::Stamp->value => __('app.stamps'),
                        CardActivityType::Redeem->value => __('app.rewards'),
                    ]),
                SelectFilter::make('period')
                    ->label(__('app.period'))
                    ->options(['1' => __('app.today'), '7' => __('app.last_7_days'), '30' => __('app.last_30_days')])
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->where('card_activities.created_at', '>=', now($timezone)->startOfDay()->subDays((int) $data['value'] - 1)->utc())),
            ])
            ->recordActions([
                Action::make('undo')
                    ->label(__('app.undo'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (CardActivity $record): bool => ! $record->isReversed()
                        && $record->card_before !== null
                        && (int) $record->getAttribute('latest_on_card') === $record->id)
                    ->requiresConfirmation()
                    ->modalHeading(__('app.undo_heading'))
                    ->modalDescription(fn (CardActivity $record): string => __('app.undo_help', [
                        'what' => $record->summary(),
                        'name' => $record->loyaltyCard->customer->name,
                    ]))
                    ->modalSubmitActionLabel(__('app.undo'))
                    ->action(function (CardActivity $record, ReverseCardActivity $reverseCardActivity): void {
                        try {
                            $reverseCardActivity->handle($record, static::staff());
                        } catch (ActivityCannotBeReversed $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title(__('app.undone'))->body($record->summary())->success()->send();
                    }),
            ]);
    }

    /**
     * @return Builder<CardActivity>
     */
    protected function operations(): Builder
    {
        // Only the latest operation on a card can be undone, so each row knows which one that is.
        $latestOnCard = CardActivity::query()
            ->from('card_activities as latest')
            ->selectRaw('max(latest.id)')
            ->whereColumn('latest.loyalty_card_id', 'card_activities.loyalty_card_id')
            ->whereNull('latest.reversed_at');

        return CardActivity::query()
            ->select('card_activities.*')
            ->selectSub($latestOnCard, 'latest_on_card')
            ->where('card_activities.merchant_id', static::shop()->id)
            ->with(['loyaltyCard.customer', 'user', 'reversedBy']);
    }
}
