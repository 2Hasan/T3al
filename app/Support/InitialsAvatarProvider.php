<?php

namespace App\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * Draws an avatar from the initials of a person or a shop, in the brand colours. It is
 * an inline SVG, so the panels never depend on an external avatar service.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $letters = Initials::of($record->name ?? null);
        $initials = e($letters);
        $direction = preg_match('/^\p{Arabic}/u', $letters) ? 'rtl' : 'ltr';

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#DCF4E7"/><text x="50%" y="50%" dy=".35em" direction="{$direction}" text-anchor="middle" font-family="Readex Pro, Tahoma, Arial, sans-serif" font-size="24" font-weight="600" fill="#16553D">{$initials}</text></svg>
SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
