<?php

namespace Tests;

use App\Enums\MerchantRole;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use App\Support\PlanFeatures;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A shop on a plan with these features, or with every feature.
     *
     * @param  array<int, string>|null  $features
     * @param  array<string, mixed>  $attributes
     */
    protected function shopWith(?array $features = null, array $attributes = []): Merchant
    {
        $plan = Plan::factory()->create(['features' => $features ?? PlanFeatures::keys()]);

        return Merchant::factory()->create(['plan_id' => $plan->id, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function memberOf(Merchant $shop, MerchantRole $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $shop->users()->attach($user, ['role' => $role->value]);

        return $user;
    }

    protected function actingInPanel(User $user, Merchant $shop): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel('merchant');
        Filament::setTenant($shop);
        // A real request also starts the panel, which limits every query to this shop.
        Filament::bootCurrentPanel();
    }

    protected function actingAsOwnerOf(Merchant $shop): User
    {
        $owner = $this->memberOf($shop, MerchantRole::Owner);
        $this->actingInPanel($owner, $shop);

        return $owner;
    }

    protected function actingAsStaffOf(Merchant $shop): User
    {
        $staff = $this->memberOf($shop, MerchantRole::Staff);
        $this->actingInPanel($staff, $shop);

        return $staff;
    }

    protected function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        return $admin;
    }
}
