<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The groups in the side menu, in the order they appear.
 */
enum PanelSection: string implements HasLabel
{
    case Today = 'today';
    case Customers = 'customers';
    case Shop = 'shop';
    case Platform = 'platform';
    case Settings = 'settings';

    public function getLabel(): string
    {
        return __('app.section_'.$this->value);
    }
}
