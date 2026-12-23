<?php

namespace Tests\Feature;

use App\Actions\RecordPayment;
use App\Actions\RemindEndingShops;
use App\Actions\SuspendExpiredMerchants;
use App\Enums\MerchantRole;
use App\Enums\MerchantStatus;
use App\Mail\SubscriptionEnding;
use App\Models\AppSetting;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RemindersTest extends TestCase
{
    use RefreshDatabase;

    private function mailIsConfigured(): void
    {
        AppSetting::storeMail(['host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'hello@example.com', 'from_name' => 'T3al']);
    }

    private function shopEndingIn(int $days, MerchantStatus $status = MerchantStatus::Active): User
    {
        $end = now()->addDays($days);
        $shop = Merchant::factory()->create(['status' => $status, 'trial_ends_at' => $end, 'paid_until' => $status === MerchantStatus::Active ? $end : null]);

        return $this->memberOf($shop, MerchantRole::Owner);
    }

    public function test_owners_are_reminded_a_week_before_and_a_day_before(): void
    {
        Mail::fake();
        $this->mailIsConfigured();
        $inAWeek = $this->shopEndingIn(7);
        $tomorrow = $this->shopEndingIn(1, MerchantStatus::Trial);
        $this->shopEndingIn(5);
        $this->shopEndingIn(30);

        $this->assertSame(2, app(RemindEndingShops::class)->handle());

        Mail::assertSent(SubscriptionEnding::class, fn (SubscriptionEnding $mail): bool => $mail->hasTo($inAWeek->email) && $mail->days === 7);
        Mail::assertSent(SubscriptionEnding::class, fn (SubscriptionEnding $mail): bool => $mail->hasTo($tomorrow->email) && $mail->days === 1);
    }

    public function test_the_reminder_leads_to_the_subscription_page(): void
    {
        $shop = $this->shopWith();

        $html = (new SubscriptionEnding($shop, 7, "https://t3al.test/app/{$shop->slug}/subscription"))->render();

        $this->assertStringContainsString("/app/{$shop->slug}/subscription", $html);
        $this->assertStringContainsString(e($shop->name), $html);
        $this->assertStringContainsString('dir="rtl"', $html);
    }

    public function test_nothing_is_sent_while_email_is_not_set_up(): void
    {
        Mail::fake();
        $this->shopEndingIn(7);

        $this->assertSame(0, app(RemindEndingShops::class)->handle());

        Mail::assertNothingSent();
    }

    public function test_a_shop_works_until_the_end_of_its_last_day_in_bahrain(): void
    {
        $lastDay = now('Asia/Bahrain')->startOfDay()->addHours(9);
        $shop = $this->shopWith(attributes: ['status' => MerchantStatus::Active, 'paid_until' => $lastDay->copy()->utc()]);

        $this->travelTo($lastDay->copy()->endOfDay()->subMinutes(5));
        $this->assertSame(0, app(SuspendExpiredMerchants::class)->handle());
        $this->assertTrue($shop->refresh()->isOperational());

        $this->travelTo($lastDay->copy()->addDay()->startOfDay()->addMinutes(5));
        $this->assertSame(1, app(SuspendExpiredMerchants::class)->handle());
        $this->assertSame(MerchantStatus::Suspended, $shop->refresh()->status);
    }

    public function test_paying_during_the_trial_keeps_the_days_that_are_left(): void
    {
        $shop = $this->shopWith(attributes: ['status' => MerchantStatus::Trial, 'trial_ends_at' => now()->addDays(10)]);
        $trialEnd = $shop->trial_ends_at;

        app(RecordPayment::class)->handle($shop, 1, '3.000', now(), null, null, null);

        $this->assertSame($trialEnd->copy()->addMonthNoOverflow()->toDateString(), $shop->refresh()->paid_until->toDateString());
    }
}
