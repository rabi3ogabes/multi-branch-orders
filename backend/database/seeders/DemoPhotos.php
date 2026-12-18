<?php

namespace Database\Seeders;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Food photography for the demo: a cover for each brand and photos of the
 * signature dishes. Dishes without a photo keep the app's photo-free card;
 * photos uploaded in the admin panel are never replaced.
 *
 * Run alone on a seeded site: php artisan db:seed --class=DemoPhotos
 */
final class DemoPhotos extends Seeder
{
    /** Brand slug => cover photo. */
    public const COVERS = [
        'burger-house' => 'cover-burger-house.jpg',
        'pizza-roma' => 'cover-pizza-roma.jpg',
        'sushi-kumo' => 'cover-sushi-kumo.jpg',
    ];

    /** Brand slug => [English dish name => photo]. */
    public const DISHES = [
        'burger-house' => ['Classic Smash' => 'classic-smash.jpg', 'Truffle Mushroom' => 'truffle-mushroom.jpg'],
        'pizza-roma' => ['Margherita' => 'margherita.jpg', 'Pepperoni' => 'pepperoni.jpg'],
        'sushi-kumo' => ['Dragon Roll' => 'dragon-roll.jpg', 'Spicy Salmon Crunch' => 'spicy-salmon-crunch.jpg'],
    ];

    public function run(): void
    {
        foreach (self::COVERS as $slug => $file) {
            $brand = Brand::query()->where('slug', $slug)->first();
            if ($brand !== null && $brand->cover_path === null) {
                $brand->update(['cover_path' => $this->publish($file)]);
            }
        }

        foreach (self::DISHES as $slug => $dishes) {
            $brandId = Brand::query()->where('slug', $slug)->value('id');
            if ($brandId === null) {
                continue;
            }
            foreach ($dishes as $name => $file) {
                Product::query()
                    ->where('brand_id', $brandId)
                    ->where('name_en', $name)
                    ->whereNull('image_path')
                    ->get()
                    ->each(fn (Product $product) => $product->update(['image_path' => $this->publish($file)]));
            }
        }
    }

    /** Copies a photo onto the public disk and returns its path there. */
    private function publish(string $file): string
    {
        $path = 'demo/'.$file;
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            $disk->put($path, (string) file_get_contents(__DIR__.'/photos/'.$file));
        }

        return $path;
    }
}
