<?php

use App\Http\Controllers\CardController;
use App\Http\Controllers\CardNotificationController;
use App\Http\Controllers\CardPictureController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrderDisplayController;
use App\Http\Controllers\ShopLogoController;
use App\Http\Controllers\WalletTrialController;
use App\Http\Middleware\RequireWallet;
use Illuminate\Support\Facades\Route;

$marketingDomain = config('t3al.domains.marketing');

Route::domain($marketingDomain ?: null)->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::view('/privacy', 'privacy')->name('privacy');
});

// Works on every domain, so the choice is saved for the page the visitor is on.
Route::get('/locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

// Customers' cards and the counter screen. Their addresses carry a code nobody can guess.
Route::middleware('throttle:public-pages')->group(function () {
    Route::get('/c/{card}', [CardController::class, 'show'])->name('cards.show');
    Route::get('/c/{card}/live', [CardController::class, 'live'])->name('cards.live');
    Route::get('/c/{card}/manifest.webmanifest', [CardController::class, 'manifest'])->name('cards.manifest');
    Route::get('/c/{card}/apple-wallet', [CardController::class, 'addToAppleWallet'])->name('cards.apple');
    Route::get('/c/{card}/google-wallet', [CardController::class, 'addToGoogleWallet'])->name('cards.google');
    Route::post('/c/{card}/notifications', [CardNotificationController::class, 'store'])->name('cards.notifications.store');
    Route::delete('/c/{card}/notifications', [CardNotificationController::class, 'destroy'])->name('cards.notifications.destroy');

    // The order numbers shown on a screen at the counter.
    Route::get('/screen/{token}', [OrderDisplayController::class, 'show'])->name('display.show');
    Route::get('/screen/{token}/live', [OrderDisplayController::class, 'live'])->name('display.live');
});

Route::get('/shops/{merchant:slug}/logo', ShopLogoController::class)->name('shops.logo');

// The sample card that the administrator opens on a phone from the wallet settings.
Route::middleware('throttle:public-pages')->get('/wallet-trial/{platform}', WalletTrialController::class)->name('wallet.trial');

// The pictures of wallet cards. Google fetches them from the signed addresses that this site gives it.
Route::middleware(['throttle:wallet-pictures', 'signed:relative'])->group(function () {
    Route::get('/pictures/stamps.png', [CardPictureController::class, 'stamps'])->name('pictures.stamps');
    Route::get('/pictures/logo.png', [CardPictureController::class, 'logo'])->name('pictures.logo');
});

// Team invitations: the link sent by email to someone invited to a shop's team.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/invite/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/invite/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');
});

// Called by Apple and Google when a saved card changes.
Route::middleware(['throttle:public-pages', RequireWallet::class])->group(fn () => Route::mobilePass());
