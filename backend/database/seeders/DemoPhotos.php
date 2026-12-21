<?php

namespace Database\Seeders;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Food photography for the demo: a cover for each brand and a photo of every
 * dish on its menu. Photos uploaded in the admin panel are never replaced.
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
        'burger-house' => [
            'Classic Smash' => 'classic-smash.jpg',
            'Truffle Mushroom' => 'truffle-mushroom.jpg',
            'Smoky BBQ' => 'smoky-bbq.jpg',
            'Crispy Chicken' => 'crispy-chicken.jpg',
            'Skin-on Fries' => 'skin-on-fries.jpg',
            'Cheese Fries' => 'cheese-fries.jpg',
            'Onion Rings' => 'onion-rings.jpg',
            'Fresh Lemon Mint' => 'lemon-mint.jpg',
            'Soft Drink' => 'soft-drink.jpg',
            'Water' => 'water.jpg',
            'Salted Caramel Shake' => 'salted-caramel-shake.jpg',
            'Warm Brownie' => 'warm-brownie.jpg',
        ],
        'pizza-roma' => [
            'Margherita' => 'margherita.jpg',
            'Pepperoni' => 'pepperoni.jpg',
            'Quattro Formaggi' => 'quattro-formaggi.jpg',
            'Vegetariana' => 'vegetariana.jpg',
            'Penne Arrabbiata' => 'penne-arrabbiata.jpg',
            'Fettuccine Alfredo' => 'fettuccine-alfredo.jpg',
            'Garlic Knots' => 'garlic-knots.jpg',
            'Burrata & Tomato' => 'burrata-tomato.jpg',
            'Caesar Salad' => 'caesar-salad.jpg',
            'Tiramisu' => 'tiramisu.jpg',
            'Pistachio Gelato' => 'pistachio-gelato.jpg',
        ],
        'sushi-kumo' => [
            'Dragon Roll' => 'dragon-roll.jpg',
            'Spicy Salmon Crunch' => 'spicy-salmon-crunch.jpg',
            'Rainbow Roll' => 'rainbow-roll.jpg',
            'Veggie Garden Roll' => 'veggie-garden-roll.jpg',
            'Salmon Nigiri (2)' => 'salmon-nigiri.jpg',
            'Tuna Sashimi (5)' => 'tuna-sashimi.jpg',
            'Chicken Katsu Curry' => 'chicken-katsu-curry.jpg',
            'Edamame' => 'edamame.jpg',
            'Miso Soup' => 'miso-soup.jpg',
            'Iced Matcha Latte' => 'iced-matcha-latte.jpg',
            'Yuzu Sparkling' => 'yuzu-sparkling.jpg',
        ],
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
