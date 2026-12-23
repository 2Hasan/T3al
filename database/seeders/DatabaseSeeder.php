<?php

namespace Database\Seeders;

use App\Actions\AddStamp;
use App\Actions\IssueLoyaltyCard;
use App\Actions\PlaceOrder;
use App\Actions\RecordPayment;
use App\Actions\RedeemReward;
use App\Enums\MerchantRole;
use App\Enums\MerchantStatus;
use App\Enums\OfferType;
use App\Models\Invitation;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use App\Support\Birthday;
use App\Support\CardPalette;
use App\Support\PlanFeatures;
use Carbon\CarbonInterface;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Fills a local database with a café that has two months of history and a few other shops,
 * so every screen has something to show. Every account has the password "password", so it
 * refuses to run on a live server. Use "php artisan admin:create" there.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private const HISTORY_DAYS = 60;

    /** Visits per weekday, Sunday first. The weekend is Friday and Saturday. */
    private const VISITS = [8, 9, 10, 11, 15, 20, 18];

    /** Customers (by their place in the list) who came at first and then stopped. */
    private const GONE = [4, 6, 11];

    private const GONE_SINCE_DAYS = 34;

    /** The hours people come. The busy ones are listed more than once. */
    private const HOURS = [7, 8, 8, 9, 10, 12, 15, 16, 17, 17, 18, 18, 19, 19, 20, 21];

    private const CUSTOMERS = [
        'مريم أحمد', 'علي حسن', 'فاطمة يوسف', 'حسن إبراهيم', 'نورة خالد', 'يوسف محمد', 'زينب علي', 'خالد عبدالله',
        'دانة سلمان', 'محمد جاسم', 'هدى راشد', 'أحمد عيسى', 'سارة فهد', 'عبدالله ناصر', 'لطيفة حمد', 'جاسم علي',
        'آمنة سعيد', 'سلمان خليفة', 'ريم منصور', 'فهد إبراهيم', 'شيخة عيسى', 'إبراهيم صالح', 'وفاء جعفر', 'ناصر محمد',
        'منى عبدالرحمن', 'راشد خالد', 'حصة علي', 'عيسى أحمد', 'عائشة يوسف', 'حمد سلطان', 'أسماء حسين', 'طلال ناصر',
    ];

    public function run(
        IssueLoyaltyCard $issueLoyaltyCard,
        AddStamp $addStamp,
        RedeemReward $redeemReward,
        PlaceOrder $placeOrder,
        RecordPayment $recordPayment,
    ): void {
        if (app()->isProduction()) {
            $this->command?->error('The demo data is for local use only. Run "php artisan admin:create" instead.');

            return;
        }

        mt_srand(17);
        $now = Carbon::now();

        try {
            $admin = User::factory()->create(['name' => 'إدارة T3al', 'email' => 'admin@t3al.app', 'is_admin' => true]);
            $owner = User::factory()->create(['name' => 'سلمان الدوسري', 'email' => 'owner@example.com']);
            $cashier = User::factory()->create(['name' => 'نور عبدالله', 'email' => 'cashier@example.com']);

            $basic = $this->plan('الأساسية', 'Basic', 'basic', '3.000', ['loyalty_cards'], 1);
            $complete = $this->plan('المتكاملة', 'Complete', 'complete', '5.000', PlanFeatures::keys(), 2);

            $this->otherShops($basic, $complete, $admin, $recordPayment, $now);

            $cafe = $this->cafe($complete, $owner, $cashier, $now);
            $this->payments($cafe, $recordPayment, $admin, $now, monthsAgo: 5);
            $cafe->update(['paid_until' => $now->copy()->addDays(24)]);

            $cards = $this->history($cafe->activeProgram(), [$cashier, $cashier, $owner], $issueLoyaltyCard, $addStamp, $redeemReward, $now);

            Carbon::setTestNow($now);
            $this->orders($cafe, $cards, $cashier, $placeOrder, $now);
            Invitation::issue($cafe, 'new-cashier@example.com', MerchantRole::Staff, $owner);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * @param  array<int, string>  $features
     */
    private function plan(string $name, string $nameEn, string $slug, string $price, array $features, int $order): Plan
    {
        return Plan::query()->create([
            'name' => $name,
            'name_en' => $nameEn,
            'slug' => $slug,
            'price_per_branch' => $price,
            'features' => $features,
            'is_active' => true,
            'sort_order' => $order,
        ]);
    }

    private function cafe(Plan $plan, User $owner, User $cashier, CarbonInterface $now): Merchant
    {
        Carbon::setTestNow($now->copy()->subMonths(5));

        $cafe = Merchant::query()->create([
            'name' => 'مقهى السيف',
            'slug' => 'seef-cafe',
            'timezone' => 'Asia/Bahrain',
            'plan_id' => $plan->id,
            'status' => MerchantStatus::Active,
            'paid_until' => $now->copy()->subMonths(5),
        ]);
        $cafe->branches()->create(['name' => 'فرع السيف']);
        $cafe->branches()->create(['name' => 'فرع الرفاع']);
        $cafe->users()->attach($owner, ['role' => MerchantRole::Owner->value]);
        $cafe->users()->attach($cashier, ['role' => MerchantRole::Staff->value]);

        $colours = CardPalette::all()[CardPalette::DEFAULT];
        $cafe->loyaltyPrograms()->create([
            'name' => 'بطاقة القهوة',
            'reward_label' => 'قهوة مجانية',
            'stamps_required' => 10,
            'background_color' => $colours['background'],
            'foreground_color' => $colours['foreground'],
            'label_color' => $colours['label'],
            'stamp_icon' => 'coffee',
            'is_active' => true,
            'terms' => 'ختم واحد لكل مشروب. المكافأة صالحة في جميع الفروع.',
        ]);

        Carbon::setTestNow($now->copy()->subDays(self::HISTORY_DAYS + 1));

        $cafe->activeProgram()->touch();
        $cafe->offers()->create(['name' => 'ختم مضاعف في بداية الأسبوع', 'type' => OfferType::Multiplier, 'multiplier' => 2, 'weekdays' => [0, 1], 'bonus_stamps' => 1, 'is_active' => true]);
        $cafe->offers()->create(['name' => 'اشتقنا لك', 'type' => OfferType::WinBack, 'inactive_days' => 30, 'bonus_stamps' => 2, 'is_active' => true]);
        $cafe->offers()->create(['name' => 'هدية يوم ميلادك', 'type' => OfferType::Birthday, 'bonus_stamps' => 3, 'is_active' => false]);

        return $cafe;
    }

    /**
     * Registers the customers over time and replays their visits through the real actions.
     *
     * @param  array<int, User>  $staff
     * @return array<int, LoyaltyCard>
     */
    private function history(LoyaltyProgram $program, array $staff, IssueLoyaltyCard $issueLoyaltyCard, AddStamp $addStamp, RedeemReward $redeemReward, CarbonInterface $now): array
    {
        $cards = [];
        $waiting = self::CUSTOMERS;

        for ($daysAgo = self::HISTORY_DAYS; $daysAgo >= 0; $daysAgo--) {
            $day = $now->copy()->setTimezone('Asia/Bahrain')->subDays($daysAgo)->startOfDay();

            while ($waiting !== [] && (count($cards) < 8 || count($cards) < count(self::CUSTOMERS) * (1 - $daysAgo / self::HISTORY_DAYS))) {
                Carbon::setTestNow($this->momentOn($day, $now));
                $birthday = mt_rand(0, 2) === 0 ? Birthday::date(mt_rand(1, 28), mt_rand(1, 12)) : null;
                $cards[] = $issueLoyaltyCard->handle($program, array_shift($waiting), '3611'.str_pad((string) (count($cards) + 1), 4, '0', STR_PAD_LEFT), $birthday);
            }

            $visitors = $this->visitorsOn($cards, $daysAgo);

            foreach ($this->momentsOn($day, $now) as $moment) {
                if ($visitors === []) {
                    break;
                }

                $card = array_shift($visitors);
                $by = $staff[mt_rand(0, count($staff) - 1)];

                Carbon::setTestNow($moment);
                $card = $addStamp->handle($card, $by, mt_rand(1, 6) === 1 ? 2 : 1);

                if ($card->rewards_available > 0 && mt_rand(0, 4) > 0) {
                    Carbon::setTestNow($moment->copy()->addMinute()->min($now));
                    $redeemReward->handle($card, $by);
                }
            }
        }

        return $cards;
    }

    /**
     * Who comes on one day, each of them once. The first customers in the list come often
     * and the last ones rarely.
     *
     * @param  array<int, LoyaltyCard>  $cards
     * @return array<int, LoyaltyCard>
     */
    private function visitorsOn(array $cards, int $daysAgo): array
    {
        return collect($cards)
            ->reject(fn (LoyaltyCard $card, int $place): bool => $daysAgo < self::GONE_SINCE_DAYS && in_array($place, self::GONE, true))
            ->sortBy(fn (LoyaltyCard $card, int $place): int => mt_rand(0, 100) + $place * 2)
            ->take((int) ceil(count($cards) * 0.6))
            ->shuffle(mt_rand())
            ->values()
            ->all();
    }

    /**
     * @return array<int, CarbonInterface>
     */
    private function momentsOn(CarbonInterface $day, CarbonInterface $now): array
    {
        $moments = [];

        for ($visit = self::VISITS[$day->dayOfWeek] + mt_rand(-3, 3); $visit > 0; $visit--) {
            $moment = $day->copy()->setTime(self::HOURS[mt_rand(0, count(self::HOURS) - 1)], mt_rand(0, 59))->utc();

            if ($moment->lte($now)) {
                $moments[] = $moment;
            }
        }

        sort($moments);

        return $moments;
    }

    private function momentOn(CarbonInterface $day, CarbonInterface $now): CarbonInterface
    {
        return $day->copy()->setTime(7, mt_rand(0, 59))->utc()->min($now);
    }

    /**
     * @param  array<int, LoyaltyCard>  $cards
     */
    private function orders(Merchant $shop, array $cards, User $cashier, PlaceOrder $placeOrder, CarbonInterface $now): void
    {
        $orders = [
            // number, minutes ago, status, customer, note
            [112, 52, 'collected', 0, null],
            [113, 44, 'collected', 3, null],
            [114, 38, 'collected', null, null],
            [115, 31, 'preparing', 5, 'بدون سكر'],
            [116, 22, 'ready', 1, null],
            [117, 14, 'ready', null, null],
            [118, 9, 'preparing', 8, null],
            [119, 6, 'preparing', null, 'كوب كبير'],
            [120, 2, 'preparing', 2, null],
        ];

        foreach ($orders as [$number, $minutes, $status, $customer, $note]) {
            Carbon::setTestNow($now->copy()->subMinutes($minutes));
            $order = $placeOrder->handle($shop, $customer === null ? null : $cards[$customer], $number, $note, $cashier);

            if ($status !== 'preparing') {
                Carbon::setTestNow($now->copy()->subMinutes(intdiv($minutes, 2)));
                $order->markReady();
            }

            if ($status === 'collected') {
                $order->markCollected();
            }
        }

        Carbon::setTestNow($now);
    }

    private function otherShops(Plan $basic, Plan $complete, User $admin, RecordPayment $recordPayment, CarbonInterface $now): void
    {
        $shops = [
            // name, slug, owner, plan, branches, joined months ago, days until the end, status
            ['مخبز الدانة', 'aldana-bakery', 'أمينة العلوي', $complete, 2, 4, 6, MerchantStatus::Active],
            ['صالون لمسة', 'lamsa-salon', 'هيا الزياني', $complete, 1, 0, 3, MerchantStatus::Trial],
            ['برغر الزاوية', 'corner-burger', 'فيصل المرزوق', $basic, 1, 0, 11, MerchantStatus::Trial],
            ['حلويات الريف', 'reef-sweets', 'عبدالعزيز كمال', $basic, 1, 3, -12, MerchantStatus::Suspended],
            ['نادي القوة', 'power-gym', 'بدر الشروقي', $complete, 3, 5, 70, MerchantStatus::Active],
        ];

        foreach ($shops as [$name, $slug, $ownerName, $plan, $branches, $monthsAgo, $daysLeft, $status]) {
            Carbon::setTestNow($monthsAgo === 0 ? $now->copy()->subDays(14 - $daysLeft) : $now->copy()->subMonths($monthsAgo));

            $shop = Merchant::query()->create([
                'name' => $name,
                'slug' => $slug,
                'timezone' => 'Asia/Bahrain',
                'plan_id' => $plan->id,
                'status' => $status,
                'trial_ends_at' => $status === MerchantStatus::Trial ? $now->copy()->addDays($daysLeft) : null,
            ]);
            $shop->users()->attach(User::factory()->create(['name' => $ownerName, 'email' => $slug.'@example.com']), ['role' => MerchantRole::Owner->value]);

            foreach (range(1, $branches) as $number) {
                $shop->branches()->create(['name' => 'فرع '.$number]);
            }

            // A stopped shop is one that did not pay its last month.
            $this->payments($shop, $recordPayment, $admin, $now, $monthsAgo, unpaid: $status === MerchantStatus::Suspended ? 1 : 0);
            Carbon::setTestNow($now);

            $shop->update([
                'status' => $status,
                'paid_until' => $status === MerchantStatus::Trial ? null : $now->copy()->addDays($daysLeft),
            ]);
        }
    }

    private function payments(Merchant $shop, RecordPayment $recordPayment, User $admin, CarbonInterface $now, int $monthsAgo, int $unpaid = 0): void
    {
        for ($month = $monthsAgo; $month > $unpaid; $month--) {
            $day = $now->copy()->subMonthsNoOverflow($month - 1)->subDays(mt_rand(1, 6));
            Carbon::setTestNow($day);
            $recordPayment->handle($shop, 1, $shop->monthlyAmount(), $day, 'TR-'.mt_rand(10000, 99999), null, $admin);
        }
    }
}
