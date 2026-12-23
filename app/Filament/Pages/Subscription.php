<?php

namespace App\Filament\Pages;

use App\Enums\MerchantStatus;
use App\Enums\PanelSection;
use App\Filament\Concerns\InteractsWithShop;
use App\Models\Merchant;
use App\Models\Plan;
use App\Support\Money;
use App\Support\PlanFeatures;
use App\Support\SupportContact;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * The shop's plan: what it includes, what it costs, how long is left and how to pay. The
 * owner can open it even after the shop has stopped, because that is when it is needed.
 */
class Subscription extends Page
{
    use InteractsWithShop;

    protected string $view = 'filament.pages.subscription';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = PanelSection::Shop;

    protected static ?int $navigationSort = 6;

    public static function canAccess(): bool
    {
        return Filament::getTenant() instanceof Merchant && static::isOwner();
    }

    public static function getNavigationLabel(): string
    {
        return __('app.subscription');
    }

    public function getTitle(): string
    {
        return __('app.subscription');
    }

    public function getSubheading(): string
    {
        return __('app.subscription_subtitle');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $shop = static::shop()->loadMissing('plan');
        $branches = $shop->branches()->count();
        $monthly = $shop->monthlyAmount($branches);

        return [
            'shop' => $shop,
            'plan' => $shop->plan,
            'branches' => $branches,
            'monthly' => $monthly,
            'daysLeft' => $shop->daysLeft(),
            'endsOn' => $shop->periodEndLabel(),
            'features' => PlanFeatures::options(),
            'otherPlans' => $this->otherPlans($shop),
            'isTrial' => $this->isTrial(),
            'contact' => SupportContact::details(),
            'payUrl' => SupportContact::whatsappUrl(__('app.pay_message', ['shop' => $shop->name, 'amount' => Money::format($monthly)])),
            'payments' => $shop->payments()->with('plan')->latest('paid_on')->latest('id')->limit(12)->get(),
        ];
    }

    /**
     * @return Collection<int, Plan>
     */
    protected function otherPlans(Merchant $shop): Collection
    {
        return Plan::query()
            ->offered()
            ->when($shop->plan_id !== null, fn (Builder $query): Builder => $query->whereKeyNot($shop->plan_id))
            ->get();
    }

    /**
     * A shop on its free trial moves between the offered plans by itself, to see what each
     * one gives. Once it pays, only the administration changes its plan.
     */
    public function tryPlanAction(): Action
    {
        return Action::make('tryPlan')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedSparkles)
            ->modalHeading(fn (array $arguments): string => __('app.try_plan_heading', ['plan' => $this->otherPlan($arguments)->label()]))
            ->modalDescription(__('app.try_plan_text'))
            ->modalSubmitActionLabel(__('app.try_plan'))
            ->action(function (array $arguments): void {
                $plan = $this->otherPlan($arguments);
                static::shop()->update(['plan_id' => $plan->id]);

                Notification::make()->title(__('app.plan_changed', ['plan' => $plan->label()]))->success()->send();

                // The menus depend on the plan, so the whole page is opened again.
                $this->redirect(static::getUrl());
            });
    }

    protected function isTrial(): bool
    {
        return static::shop()->status === MerchantStatus::Trial && static::shop()->isOperational();
    }

    /**
     * @param  array{plan?: int|string}  $arguments
     */
    protected function otherPlan(array $arguments): Plan
    {
        abort_unless($this->isTrial(), 403);

        return $this->otherPlans(static::shop())->find($arguments['plan'] ?? null) ?? abort(404);
    }

    public function changePlanUrl(Plan $plan): ?string
    {
        return SupportContact::whatsappUrl(__('app.change_plan_message', [
            'shop' => static::shop()->name,
            'plan' => $plan->label(),
        ]));
    }
}
