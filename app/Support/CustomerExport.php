<?php

namespace App\Support;

use App\Models\LoyaltyCard;
use App\Models\Merchant;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The shop's customers as a spreadsheet file (CSV) that Excel opens with Arabic intact.
 */
final class CustomerExport
{
    public static function download(Merchant $shop): StreamedResponse
    {
        return response()->streamDownload(function () use ($shop): void {
            $file = fopen('php://output', 'w');

            // Excel needs this mark to read the file as UTF-8.
            fwrite($file, "\xEF\xBB\xBF");
            self::row($file, [
                __('app.name'),
                __('app.phone'),
                __('app.birthday'),
                __('app.card'),
                __('app.current_stamps'),
                __('app.rewards_available'),
                __('app.lifetime_stamps'),
                __('app.rewards_redeemed'),
                __('app.last_visit'),
                __('app.joined'),
            ]);

            $shop->loyaltyCards()->with(['customer', 'loyaltyProgram'])->lazyById()->each(fn (LoyaltyCard $card) => self::row($file, [
                $card->customer->name,
                $card->customer->phone,
                Birthday::label($card->customer->birthday),
                $card->loyaltyProgram->name,
                $card->stamps,
                $card->rewards_available,
                $card->lifetime_stamps,
                $card->rewards_redeemed,
                $card->last_visit_at?->setTimezone($shop->timezone)->format('Y-m-d H:i'),
                $card->created_at->setTimezone($shop->timezone)->format('Y-m-d'),
            ]));

            fclose($file);
        }, 'customers-'.now($shop->timezone)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A cell that starts with one of these characters runs as a formula in Excel. Names are
     * typed by people, so such cells get a leading apostrophe.
     *
     * @param  resource  $file
     * @param  array<int, string|int|null>  $cells
     */
    private static function row($file, array $cells): void
    {
        fputcsv($file, array_map(
            fn (string|int|null $cell): string => preg_match('/^[=+\-@\t\r]/', (string) $cell) ? "'".$cell : (string) $cell,
            $cells,
        ), escape: '');
    }
}
