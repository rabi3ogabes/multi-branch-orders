<?php

namespace App\Domain\Menu\Builder;

/** How a customer puts a product together. */
enum OrderStyle: string
{
    /** A list of choices, as every product has always had. */
    case Standard = 'standard';

    /** The visual builder: the dish takes shape on screen, layer by layer. */
    case Builder = 'builder';

    public function label(): string
    {
        $label = __('admin_catalog.products.style.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
