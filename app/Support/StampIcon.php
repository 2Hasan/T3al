<?php

namespace App\Support;

/**
 * The pictures a shop can put inside its stamps. The drawings are in the
 * stamp-icon Blade component.
 */
final class StampIcon
{
    public const DEFAULT = 'smile';

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return ['smile', 'coffee', 'burger', 'cake', 'scissors', 'heart', 'star', 'bolt', 'check'];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::keys() as $key) {
            $options[$key] = __('app.stamp_icon_'.$key);
        }

        return $options;
    }

    public static function valid(mixed $value): string
    {
        return is_string($value) && in_array($value, self::keys(), true) ? $value : self::DEFAULT;
    }
}
