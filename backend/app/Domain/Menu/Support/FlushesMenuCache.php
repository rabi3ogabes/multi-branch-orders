<?php

namespace App\Domain\Menu\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Any change to a menu row invalidates the brand's cached menus.
 */
trait FlushesMenuCache
{
    abstract public function menuBrandId(): ?int;

    public static function bootFlushesMenuCache(): void
    {
        $flush = static function (Model $model): void {
            /** @var self $model */
            $brandId = $model->menuBrandId();
            if ($brandId !== null) {
                app(MenuCache::class)->bump($brandId);
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
