<?php

namespace App\Support;

/**
 * Ready-made card colours, so a shop gets a good-looking card without choosing
 * three colours by hand. Every text colour here reaches 4.5:1 on its background.
 */
final class CardPalette
{
    public const DEFAULT = 'forest';

    /**
     * @return array<string, array{background: string, foreground: string, label: string}>
     */
    public static function all(): array
    {
        return [
            'forest' => ['background' => '#134533', 'foreground' => '#BEE9D1', 'label' => '#D3E8DC'],
            'mint' => ['background' => '#BEE9D1', 'foreground' => '#16553D', 'label' => '#1D4A37'],
            'coffee' => ['background' => '#3B2416', 'foreground' => '#F3DCC3', 'label' => '#E7D7C9'],
            'night' => ['background' => '#16213A', 'foreground' => '#BFD3FF', 'label' => '#D6DEEF'],
            'berry' => ['background' => '#5A1833', 'foreground' => '#FFCFDD', 'label' => '#F3D6DF'],
            'sun' => ['background' => '#FFE3A3', 'foreground' => '#5C3A00', 'label' => '#5C4108'],
            'sky' => ['background' => '#D3E8FB', 'foreground' => '#134A77', 'label' => '#1F4766'],
            'charcoal' => ['background' => '#22262B', 'foreground' => '#FFFFFF', 'label' => '#D5DAE0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (array_keys(self::all()) as $key) {
            $options[$key] = __('app.palette_'.$key);
        }

        return $options;
    }

    /**
     * The palette that has exactly these colours, or null when the shop mixed its own.
     */
    public static function match(?string $background, ?string $foreground, ?string $label): ?string
    {
        foreach (self::all() as $key => $colours) {
            if (strcasecmp($colours['background'], (string) $background) === 0
                && strcasecmp($colours['foreground'], (string) $foreground) === 0
                && strcasecmp($colours['label'], (string) $label) === 0) {
                return $key;
            }
        }

        return null;
    }
}
