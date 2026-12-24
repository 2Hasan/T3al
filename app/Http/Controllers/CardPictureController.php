<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Support\CardPicture;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves the pictures of wallet cards to Google, which fetches them from an address. The address
 * describes the whole picture, so what it shows never changes.
 */
class CardPictureController extends Controller
{
    /** The sizes Google asks for: a picture across the card, and a logo that it cuts to a circle. */
    private const STAMPS = [1032, 336];

    private const LOGO = 660;

    public function stamps(Request $request): Response
    {
        return $this->picture(CardPicture::stamps($request->query(), $request->integer('stamps'), $request->integer('required'), ...self::STAMPS));
    }

    public function logo(Request $request): Response
    {
        $shop = Merchant::query()->firstWhere('slug', $request->query('shop'));

        return $this->picture(CardPicture::logo($request->query(), $shop?->logoFile(), self::LOGO));
    }

    private function picture(string $file): Response
    {
        return response($file, headers: [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
