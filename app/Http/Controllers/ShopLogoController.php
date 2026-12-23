<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a shop's logo. The file stays in private storage, so logos work on servers
 * where the public storage link was never created.
 */
class ShopLogoController extends Controller
{
    public function __invoke(Merchant $merchant): Response
    {
        $path = Merchant::LOGO_FOLDER.'/'.basename((string) $merchant->logo_path);

        abort_unless($path === $merchant->logo_path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: [
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
}
