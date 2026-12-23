<?php

namespace App\Filament\Pages\Tenancy;

use App\Enums\MerchantRole;
use App\Filament\Resources\LoyaltyPrograms\LoyaltyProgramResource;
use App\Models\Merchant;
use App\Models\Plan;
use App\Support\Money;
use App\Support\PlanFeatures;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shown right after sign-up: creates the shop, makes the user its owner and
 * gives it a ready-to-use stamp card so the first customer can join immediately.
 */
class RegisterMerchant extends RegisterTenant
{
    /** Where the plan chosen on the home page waits until the account exists. */
    private const CHOSEN_PLAN = 'chosen_plan';

    /**
     * Keeps the plan a visitor chose from the price list. The value comes from the address
     * bar, so anything that is not an offered plan is ignored.
     */
    public static function rememberPlan(mixed $slug): void
    {
        $plan = is_string($slug) ? Plan::query()->offered()->where('slug', $slug)->first() : null;

        if ($plan !== null) {
            session([self::CHOSEN_PLAN => $plan->id]);
        }
    }

    public static function getLabel(): string
    {
        return __('app.register_shop');
    }

    public function getSubheading(): string
    {
        return __('app.register_shop_help');
    }

    public function form(Schema $schema): Schema
    {
        $plans = Plan::query()->offered()->get();

        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('app.shop_name'))
                    ->placeholder(__('app.shop_name_placeholder'))
                    ->required()
                    ->maxLength(60)
                    ->autofocus(),
                TextInput::make('reward_label')
                    ->label(__('app.reward_after_10'))
                    ->placeholder(__('app.free_coffee'))
                    ->helperText(__('app.reward_after_10_help'))
                    ->required()
                    ->maxLength(40),
                Radio::make('plan_id')
                    ->label(__('app.trial_plan'))
                    ->helperText(__('app.trial_plan_help'))
                    ->options($plans->mapWithKeys(fn (Plan $plan): array => [$plan->id => $plan->label()])->all())
                    ->descriptions($plans->mapWithKeys(fn (Plan $plan): array => [$plan->id => $this->describe($plan)])->all())
                    ->default(($plans->find(session(self::CHOSEN_PLAN)) ?? $plans->first())?->id)
                    ->required()
                    // With a single plan there is nothing to choose.
                    ->visible($plans->count() > 1),
            ]);
    }

    /**
     * What the plan includes and what it costs after the trial, in one line.
     */
    protected function describe(Plan $plan): string
    {
        $features = array_filter(PlanFeatures::options(), fn (string $label, string $key): bool => $plan->includes($key), ARRAY_FILTER_USE_BOTH);

        return __('app.trial_plan_description', [
            'features' => implode(__('app.list_separator'), $features),
            'price' => Money::format($plan->price_per_branch),
        ]);
    }

    /**
     * @param  array{name: string, reward_label: string, plan_id?: int|string}  $data
     */
    protected function handleRegistration(array $data): Merchant
    {
        return DB::transaction(function () use ($data): Merchant {
            $merchant = Merchant::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'timezone' => config('t3al.timezone'),
                'trial_ends_at' => now()->addDays(config('t3al.trial_days')),
                'plan_id' => $data['plan_id'] ?? Plan::query()->offered()->value('id'),
            ]);

            $merchant->branches()->create(['name' => $data['name']]);

            $merchant->users()->attach(auth()->id(), ['role' => MerchantRole::Owner->value]);

            $merchant->loyaltyPrograms()->create([
                'name' => $this->cardNameFor($data['name']),
                'reward_label' => $data['reward_label'],
                'stamps_required' => 10,
            ]);

            session()->forget(self::CHOSEN_PLAN);

            return $merchant;
        });
    }

    /**
     * A long shop name leaves no room for the word "card", so it stands on the card by itself.
     */
    protected function cardNameFor(string $shop): string
    {
        $name = __('app.first_card_name', ['shop' => $shop]);

        return Str::length($name) > LoyaltyProgramResource::MAX_NAME_LENGTH ? $shop : $name;
    }

    protected function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'shop';

        do {
            $slug = $base.'-'.Str::lower(Str::random(4));
        } while (Merchant::where('slug', $slug)->exists());

        return $slug;
    }
}
