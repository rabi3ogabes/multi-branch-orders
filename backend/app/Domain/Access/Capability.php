<?php

namespace App\Domain\Access;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * One admin area: a page or a resource. Its name, icon, section and whether
 * the signed-in account may open it all come from the area itself, so this
 * list can never promise more than the panel allows.
 */
final readonly class Capability
{
    /**
     * @param  class-string<Page>|class-string<resource>  $target
     * @param  bool  $requestable  Staff may ask HQ for it (system tools are HQ's alone).
     */
    public function __construct(
        public string $key,
        public string $target,
        public bool $requestable = true,
    ) {}

    public function label(): string
    {
        $label = $this->target::getNavigationLabel();

        // A label given as HTML is shown here as its text.
        return $label instanceof Htmlable ? strip_tags($label->toHtml()) : $label;
    }

    /** What the area is for, in one line. */
    public function hint(): string
    {
        return __("admin_access.capabilities.{$this->key}");
    }

    public function icon(): string|BackedEnum|Htmlable|null
    {
        return $this->target::getNavigationIcon();
    }

    public function group(): ?string
    {
        $group = $this->target::getNavigationGroup();

        return $group instanceof UnitEnum ? $group->name : $group;
    }

    /** The signed-in account may open it. */
    public function available(): bool
    {
        return $this->target::canAccess();
    }

    public function url(): string
    {
        return is_subclass_of($this->target, Resource::class)
            ? $this->target::getUrl('index')
            : $this->target::getUrl();
    }
}
