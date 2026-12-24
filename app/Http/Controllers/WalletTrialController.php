<?php

namespace App\Http\Controllers;

use App\Actions\SyncGoogleWalletPass;
use App\Support\StampCardPassBuilder;
use App\Support\WalletTrial;
use Illuminate\Http\Request;
use Spatie\LaravelMobilePass\Enums\Platform;
use Spatie\LaravelMobilePass\Support\Apple\DownloadableMobilePass;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Opens the sample card on the administrator's phone. Nobody is signed in there, so the address
 * in the QR code is signed and works for a short time.
 */
class WalletTrialController extends Controller
{
    public function __invoke(Request $request, Platform $platform, SyncGoogleWalletPass $syncGoogleWalletPass): Response
    {
        if (! $request->hasValidSignature()) {
            return $this->failed(403);
        }

        try {
            return match ($platform) {
                Platform::Apple => (new DownloadableMobilePass(StampCardPassBuilder::forCard(WalletTrial::card())->generate(), 'card'))->toResponse($request),
                Platform::Google => $syncGoogleWalletPass->create(WalletTrial::card())->toResponse($request),
            };
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed(502);
        }
    }

    private function failed(int $status): Response
    {
        return response()->view('errors.layout', [
            'error' => 'wallet_trial',
            'exception' => new HttpException($status),
        ], $status);
    }
}
