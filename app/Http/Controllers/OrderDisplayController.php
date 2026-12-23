<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Merchant;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The screen customers watch at the counter: the order numbers being prepared and the
 * ones ready to collect. It shows numbers only, never names or phone numbers.
 */
class OrderDisplayController extends Controller
{
    private const MAX_PER_LANE = 24;

    public function show(string $token): View
    {
        $shop = $this->shop($token);

        return view('order-display', [
            'shop' => $shop,
            'token' => $token,
            'lanes' => $this->lanes($shop),
        ]);
    }

    public function live(string $token): JsonResponse
    {
        return response()->json($this->lanes($this->shop($token)));
    }

    private function shop(string $token): Merchant
    {
        $shop = Merchant::query()->with('plan')->where('display_token', $token)->firstOrFail();

        abort_unless($shop->isOperational() && $shop->hasFeature('order_queue'), 404);

        return $shop;
    }

    /**
     * @return array{preparing: Collection<int, array{id: int, number: int}>, ready: Collection<int, array{id: int, number: int}>}
     */
    private function lanes(Merchant $shop): array
    {
        $newest = fn (OrderStatus $status, string $column): Collection => Order::query()
            ->where('merchant_id', $shop->id)
            ->where('status', $status)
            ->current()
            ->latest($column)
            ->limit(self::MAX_PER_LANE)
            ->get(['id', 'number'])
            ->map(fn (Order $order): array => ['id' => $order->id, 'number' => $order->number]);

        return [
            'preparing' => $newest(OrderStatus::Preparing, 'id')->reverse()->values(),
            'ready' => $newest(OrderStatus::Ready, 'ready_at'),
        ];
    }
}
