<?php

namespace App\Http\Controllers;

use App\Actions\SyncAppleWalletPass;
use App\Actions\SyncGoogleWalletPass;
use App\Enums\OrderStatus;
use App\Models\LoyaltyCard;
use App\Support\AppleWallet;
use App\Support\Brand;
use App\Support\GoogleWallet;
use App\Support\StampOffers;
use App\Support\WebPush;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Spatie\LaravelMobilePass\Enums\Platform;

/**
 * The customer's own page: the code to show at the till, the stamps, and orders that are
 * on their way. The address contains the card's unguessable code, so nobody else can
 * open it, and the page never offers anything that changes the balance.
 */
class CardController extends Controller
{
    private const RECENT_ACTIVITIES = 8;

    public function show(LoyaltyCard $card): View
    {
        $data = $this->cardData($card);
        $walletsAllowed = $data['shop']->hasFeature('loyalty_cards');

        return view('card', [
            ...$data,
            'live' => $this->liveParts($data),
            'qrCode' => (new QRCode)->render($card->code),
            'pushKey' => $data['takesOrders'] ? WebPush::publicKey() : null,
            'appleWalletEnabled' => $walletsAllowed && AppleWallet::isConfigured(),
            'googleWalletEnabled' => $walletsAllowed && GoogleWallet::isConfigured(),
        ]);
    }

    /**
     * The parts of the page that change during a visit. The page asks for them regularly,
     * so new stamps and ready orders appear without a refresh.
     */
    public function live(LoyaltyCard $card): JsonResponse
    {
        return response()
            ->json($this->liveParts($this->cardData($card)))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Lets the customer add the card to the phone's home screen. iPhones only deliver
     * notifications to pages added this way.
     */
    public function manifest(LoyaltyCard $card): JsonResponse
    {
        $page = route('cards.show', $card, absolute: false);

        return response()->json([
            'id' => $page,
            'name' => $card->merchant->name,
            'short_name' => $card->merchant->name,
            'start_url' => $page,
            'scope' => $page,
            'display' => 'standalone',
            'lang' => app()->getLocale(),
            'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
            'background_color' => '#F3F8F5',
            'theme_color' => '#F3F8F5',
            'icons' => [
                ['src' => Brand::picture('icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => Brand::picture('icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => Brand::picture('icons/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }

    public function addToAppleWallet(LoyaltyCard $card, SyncAppleWalletPass $syncAppleWalletPass): RedirectResponse
    {
        abort_unless(AppleWallet::isConfigured() && $card->loyaltyProgram->merchant->hasFeature('loyalty_cards'), 404);

        $pass = $card->walletPass(Platform::Apple) ?? $syncAppleWalletPass->handle($card);

        return redirect()->away($pass->addToWalletUrl());
    }

    public function addToGoogleWallet(LoyaltyCard $card, SyncGoogleWalletPass $syncGoogleWalletPass): RedirectResponse
    {
        abort_unless(GoogleWallet::isConfigured() && $card->loyaltyProgram->merchant->hasFeature('loyalty_cards'), 404);

        return redirect()->away($syncGoogleWalletPass->create($card)->addToWalletUrl());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{version: string, status: string, details: string, stamps: int, ready: Collection<int, int>, open: bool}
     */
    private function liveParts(array $data): array
    {
        $status = view('card.status', $data)->render();
        $details = view('card.details', $data)->render();

        return [
            'version' => md5($status.$details),
            'status' => $status,
            'details' => $details,
            'stamps' => $data['card']->lifetime_stamps,
            'ready' => $data['orders']->where('status', OrderStatus::Ready)->pluck('id')->values(),
            'open' => $data['orders']->isNotEmpty(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cardData(LoyaltyCard $card): array
    {
        $card->load('loyaltyProgram', 'merchant.plan', 'customer');
        $shop = $card->merchant;
        $takesOrders = $shop->isOperational() && $shop->hasFeature('order_queue');

        return [
            'card' => $card,
            'program' => $card->loyaltyProgram,
            'shop' => $shop,
            'takesOrders' => $takesOrders,
            'orders' => $takesOrders
                ? $card->orders()
                    ->current()
                    ->latest('ready_at')->oldest('id')
                    ->get()
                    ->sortByDesc(fn ($order): bool => $order->status === OrderStatus::Ready)
                    ->values()
                : collect(),
            'offers' => $shop->isOperational() ? StampOffers::applying($card, $shop, now()) : collect(),
            'activities' => $card->activities()->counted()->latest('id')->limit(self::RECENT_ACTIVITIES)->get(),
        ];
    }
}
