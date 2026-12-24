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
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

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

        return view('card', [
            ...$data,
            'live' => $this->liveParts($data),
            'qrCode' => (new QRCode)->render($card->code),
            'pushKey' => $data['takesOrders'] ? WebPush::publicKey() : null,
            'wallets' => $data['shop']->hasFeature('loyalty_cards') ? $this->wallets() : [],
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

    public function addToAppleWallet(LoyaltyCard $card, SyncAppleWalletPass $syncAppleWalletPass): Response
    {
        abort_unless(AppleWallet::isOffered() && $card->merchant->hasFeature('loyalty_cards'), 404);

        return $this->walletCard($card, fn (): Response => $syncAppleWalletPass->create($card)->toResponse(request()));
    }

    public function addToGoogleWallet(LoyaltyCard $card, SyncGoogleWalletPass $syncGoogleWalletPass): Response
    {
        abort_unless(GoogleWallet::isOffered() && $card->merchant->hasFeature('loyalty_cards'), 404);

        return $this->walletCard($card, fn (): Response => $syncGoogleWalletPass->create($card)->toResponse(request()));
    }

    /**
     * The wallets to offer on this device. A phone has one of them, and a computer may belong to
     * somebody with either.
     *
     * @return list<string>
     */
    private function wallets(): array
    {
        $device = (string) request()->userAgent();

        return array_keys(array_filter([
            'apple' => AppleWallet::isOffered() && ! str_contains($device, 'Android'),
            'google' => GoogleWallet::isOffered() && ! Str::contains($device, ['iPhone', 'iPad', 'iPod']),
        ]));
    }

    /**
     * A wallet that does not work brings the customer back to the card, which works without it.
     *
     * @param  Closure(): Response  $walletCard
     */
    private function walletCard(LoyaltyCard $card, Closure $walletCard): Response
    {
        try {
            return $walletCard();
        } catch (Throwable $exception) {
            report($exception);

            return to_route('cards.show', $card)->withFragment('wallet')->with('walletFailed', true);
        }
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
