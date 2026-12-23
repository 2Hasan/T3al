<?php

namespace Tests\Feature;

use App\Actions\AddStamp;
use App\Actions\RedeemReward;
use App\Actions\ReverseCardActivity;
use App\Enums\MerchantRole;
use App\Exceptions\ActivityCannotBeReversed;
use App\Filament\Pages\ScanCard;
use App\Models\LoyaltyCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UndoTest extends TestCase
{
    use RefreshDatabase;

    private function stamp(LoyaltyCard $card, User $by, int $quantity = 1): LoyaltyCard
    {
        return app(AddStamp::class)->handle($card, $by, $quantity);
    }

    public function test_undoing_a_stamp_brings_back_the_card_exactly(): void
    {
        $card = LoyaltyCard::factory()->create(['stamps' => 9, 'lifetime_stamps' => 9, 'last_visit_at' => now()->subWeek()]);
        $before = $card->refresh()->balanceSnapshot();
        $staff = $this->memberOf($card->merchant, MerchantRole::Staff);

        $card = $this->stamp($card, $staff, 3);
        $this->assertSame([2, 1], [$card->stamps, $card->rewards_available], 'The card filled up and started again.');

        app(ReverseCardActivity::class)->handle($card->activities()->sole(), $staff);

        $this->assertSame($before, $card->refresh()->balanceSnapshot());
    }

    public function test_an_undone_operation_stays_in_the_log_with_who_undid_it(): void
    {
        $card = LoyaltyCard::factory()->create();
        $staff = $this->memberOf($card->merchant, MerchantRole::Staff);
        $owner = $this->memberOf($card->merchant, MerchantRole::Owner);
        $this->stamp($card, $staff);

        app(ReverseCardActivity::class)->handle($card->activities()->sole(), $owner);

        $activity = $card->activities()->sole();
        $this->assertTrue($activity->isReversed());
        $this->assertSame($owner->id, $activity->reversed_by);
        $this->assertSame($staff->id, $activity->user_id);
    }

    public function test_a_redeemed_reward_can_be_given_back(): void
    {
        $card = LoyaltyCard::factory()->withRewards(1)->create();
        $staff = $this->memberOf($card->merchant, MerchantRole::Staff);
        app(RedeemReward::class)->handle($card, $staff);

        app(ReverseCardActivity::class)->handle($card->activities()->sole(), $staff);

        $this->assertSame([1, 0], [$card->refresh()->rewards_available, $card->rewards_redeemed]);
    }

    public function test_only_the_latest_operation_can_be_undone(): void
    {
        $card = LoyaltyCard::factory()->create();
        $staff = $this->memberOf($card->merchant, MerchantRole::Staff);
        $this->stamp($card, $staff);
        $first = $card->activities()->sole();
        $this->stamp($card, $staff);

        $this->expectException(ActivityCannotBeReversed::class);
        app(ReverseCardActivity::class)->handle($first, $staff);
    }

    public function test_a_cashier_can_undo_only_their_own_recent_operation(): void
    {
        $card = LoyaltyCard::factory()->create();
        $staff = $this->memberOf($card->merchant, MerchantRole::Staff);
        $colleague = $this->memberOf($card->merchant, MerchantRole::Staff);
        $owner = $this->memberOf($card->merchant, MerchantRole::Owner);
        $this->stamp($card, $staff);
        $activity = $card->activities()->sole();

        $this->assertTrue(ReverseCardActivity::allowed($activity, $card, $staff));
        $this->assertFalse(ReverseCardActivity::allowed($activity, $card, $colleague));

        $this->travel(ReverseCardActivity::STAFF_WINDOW_MINUTES + 1)->minutes();
        $this->assertFalse(ReverseCardActivity::allowed($activity, $card, $staff));
        $this->assertTrue(ReverseCardActivity::allowed($activity, $card, $owner));
    }

    public function test_the_cashier_undoes_a_stamp_from_the_till(): void
    {
        $card = LoyaltyCard::factory()->create();
        $this->actingAsStaffOf($card->merchant);

        $page = Livewire::test(ScanCard::class)->call('lookupScanned', $card->code)->call('addStamp');
        $page->call('undo', $card->activities()->sole()->id)->assertNotified(__('app.undone'));

        $this->assertSame(0, $card->refresh()->stamps);
    }

    public function test_the_till_cannot_undo_an_operation_on_a_card_that_is_not_open(): void
    {
        $card = LoyaltyCard::factory()->create();
        $other = LoyaltyCard::factory()->create(['loyalty_program_id' => $card->loyalty_program_id]);
        $staff = $this->actingAsStaffOf($card->merchant);
        $this->stamp($other, $staff);

        Livewire::test(ScanCard::class)
            ->call('lookupScanned', $card->code)
            ->call('undo', $other->activities()->sole()->id);

        $this->assertSame(1, $other->refresh()->stamps);
    }
}
