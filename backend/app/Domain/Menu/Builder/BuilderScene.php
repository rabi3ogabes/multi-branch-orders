<?php

namespace App\Domain\Menu\Builder;

/**
 * What the dish is built on. Board, bowl and plate are seen from above: each
 * choice's picture lies over the last. A stack is seen from the side: each
 * picture sits on top of the one below, and the base's top half closes it.
 */
enum BuilderScene: string
{
    case Board = 'board';
    case Bowl = 'bowl';
    case Plate = 'plate';
    case Stack = 'stack';

    public function label(): string
    {
        $label = __('admin_catalog.products.scene.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $scene) {
            $options[$scene->value] = $scene->label();
        }

        return $options;
    }
}
