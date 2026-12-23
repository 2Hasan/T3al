<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Support\AppleWallet;
use App\Support\GoogleWallet;
use App\Support\PlanFeatures;
use App\Support\SupportContact;
use chillerlan\QRCode\QRCode;
use Filament\Facades\Filament;
use Illuminate\View\View;

/**
 * The marketing page. Prices come from the plans in the admin panel, and wallet claims
 * appear only when this site can really issue wallet cards.
 */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        $panel = Filament::getPanel('merchant');
        $user = auth()->user();

        return view('welcome', [
            'plans' => Plan::query()->offered()->get(),
            'features' => PlanFeatures::options(),
            'walletsAvailable' => AppleWallet::isConfigured() || GoogleWallet::isConfigured(),
            'whatsappUrl' => SupportContact::whatsappUrl(__('app.support_hello')),
            'trialDays' => config('t3al.trial_days'),
            'startUrl' => $user === null ? $panel->getRegistrationUrl() : route($user->is_admin ? 'filament.admin.pages.dashboard' : 'filament.merchant.tenant'),
            'loginUrl' => $user === null ? $panel->getLoginUrl() : null,
            'demoQrCode' => (new QRCode)->render(route('home')),
        ]);
    }
}
