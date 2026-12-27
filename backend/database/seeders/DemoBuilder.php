<?php

namespace Database\Seeders;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Menu\Builder\BuilderScene;
use App\Domain\Menu\Builder\OrderStyle;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\OptionGroup;
use App\Domain\Menu\Models\Product;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Craft Kitchen: a demo brand whose pizza, burger, pasta, tacos and salad are
 * ordered with the visual dish builder, next to drinks ordered the standard way.
 * The ingredient pictures are cut-out photos in database/seeders/builder. The
 * layers of a dish share one canvas, so they line up when stacked.
 *
 * Idempotent. Run alone on a seeded site: php artisan db:seed --class=DemoBuilder
 */
final class DemoBuilder extends Seeder
{
    public const SLUG = 'craft-kitchen';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must never be seeded in production.');
        }

        app(TenantContext::class)->bypass(function (): void {
            $company = Company::query()->where('slug', 'saffron-table')->first()
                ?? Company::create(['slug' => 'saffron-table', 'name' => 'Saffron Table Group', 'currency' => 'QAR', 'timezone' => 'Asia/Qatar']);

            $brand = Brand::updateOrCreate(['slug' => self::SLUG], [
                'company_id' => $company->id,
                'name_en' => 'Craft Kitchen',
                'name_ar' => 'كرافت كيتشن',
                'tagline_en' => 'Build it your way, layer by layer.',
                'tagline_ar' => 'اصنع طبقك بنفسك، طبقة بطبقة.',
                'colors' => ['primary' => '#B4532A', 'secondary' => '#231C18'],
                'is_active' => true,
                'sort' => 10,
            ]);
            // The photographed cover replaces the earlier drawn one, never an upload.
            if ($brand->cover_path === null || $brand->cover_path === 'demo/builder/brand-cover.jpg') {
                $brand->update(['cover_path' => $this->publish('brand-photo.jpg')]);
            }

            $hours = array_fill_keys(['sat', 'sun', 'mon', 'tue', 'wed', 'thu'], [['11:00', '02:00']]) + ['fri' => [['12:30', '02:00']]];
            Branch::updateOrCreate(['slug' => 'craft-kitchen-west-bay-lagoon'], [
                'brand_id' => $brand->id,
                'name_en' => 'West Bay Lagoon',
                'name_ar' => 'لاقونا الخليج الغربي',
                'address_en' => 'Lagoon Plaza, West Bay Lagoon, Doha',
                'address_ar' => 'لاقون بلازا، الخليج الغربي لاقونا، الدوحة',
                'phone' => '+97444000401',
                'lat' => 25.3420,
                'lng' => 51.5300,
                'delivery_zone' => DemoSeeder::zone(25.3420, 51.5300, 9.0, 7),
                'timezone' => 'Asia/Qatar',
                'opening_hours' => $hours,
                'status' => BranchStatus::Open,
                'busy_extra_minutes' => 15,
                'auto_accept' => true,
                'max_parallel_orders' => 14,
                'google_review_url' => 'https://search.google.com/local/writereview?placeid=demo-craft-kitchen',
                'is_active' => true,
            ]);

            $this->seedMenu($brand);
        });
    }

    private function seedMenu(Brand $brand): void
    {
        Category::query()->where('brand_id', $brand->id)->delete();

        $build = Category::create(['brand_id' => $brand->id, 'name_en' => 'Build your own', 'name_ar' => 'اصنعه بنفسك', 'sort' => 0]);
        foreach (self::dishes() as $sort => $dish) {
            $product = Product::create([
                'category_id' => $build->id,
                'name_en' => $dish['en'],
                'name_ar' => $dish['ar'],
                'description_en' => $dish['desc_en'],
                'description_ar' => $dish['desc_ar'],
                'base_price' => $dish['price'],
                'prep_minutes' => $dish['prep'],
                'calories' => $dish['kcal'],
                'is_featured' => true,
                'sort' => $sort,
                'order_style' => OrderStyle::Builder,
                'builder_scene' => $dish['scene'],
                'image_path' => $this->publish($dish['art'].'/photo.jpg'),
            ]);

            foreach ($dish['groups'] as $groupSort => $group) {
                $optionGroup = OptionGroup::create([
                    'product_id' => $product->id,
                    'name_en' => $group['en'],
                    'name_ar' => $group['ar'],
                    'min_select' => $group['min'],
                    'max_select' => $group['max'],
                    'sort' => $groupSort,
                ]);
                foreach ($group['options'] as $optionSort => $option) {
                    [$en, $ar, $delta, $art] = $option;
                    $top = $option[4] ?? null;
                    Option::create([
                        'option_group_id' => $optionGroup->id,
                        'name_en' => $en,
                        'name_ar' => $ar,
                        'price_delta' => $delta,
                        'is_default' => $optionSort === 0 && $group['min'] > 0,
                        'sort' => $optionSort,
                        'layer_path' => $this->publish($dish['art'].'/'.$art.'.webp'),
                        'layer_top_path' => $top === null ? null : $this->publish($dish['art'].'/'.$top.'.webp'),
                    ]);
                }
            }
        }

        $drinks = Category::create(['brand_id' => $brand->id, 'name_en' => 'Drinks', 'name_ar' => 'المشروبات', 'sort' => 1]);
        $size = ['en' => 'Size', 'ar' => 'الحجم', 'min' => 1, 'max' => 1, 'options' => [['Regular', 'عادي', 0], ['Large', 'كبير', 400]]];
        foreach ([
            ['Fresh Lemon Mint', 'ليمون بالنعناع', 1600, 'Squeezed to order, crushed mint, a little sugar.', 'يُعصر عند الطلب، نعناع مهروس، وقليل من السكر.', 'lemon-mint'],
            ['Iced Hibiscus', 'كركديه مثلج', 1500, 'Cold-steeped hibiscus with orange peel.', 'كركديه منقوع على البارد مع قشر البرتقال.', 'iced-hibiscus'],
            ['Sparkling Water', 'مياه فوارة', 900, null, null, 'sparkling-water'],
        ] as $sort => [$en, $ar, $price, $descEn, $descAr, $photo]) {
            $product = Product::create([
                'category_id' => $drinks->id,
                'name_en' => $en,
                'name_ar' => $ar,
                'description_en' => $descEn,
                'description_ar' => $descAr,
                'base_price' => $price,
                'prep_minutes' => 3,
                'sort' => $sort,
                'image_path' => $this->publish('drinks/'.$photo.'.jpg'),
            ]);
            if ($descEn !== null) {
                $group = OptionGroup::create(['product_id' => $product->id, 'name_en' => $size['en'], 'name_ar' => $size['ar'], 'min_select' => 1, 'max_select' => 1, 'sort' => 0]);
                foreach ($size['options'] as $optionSort => [$optionEn, $optionAr, $delta]) {
                    Option::create(['option_group_id' => $group->id, 'name_en' => $optionEn, 'name_ar' => $optionAr, 'price_delta' => $delta, 'is_default' => $optionSort === 0, 'sort' => $optionSort]);
                }
            }
        }
    }

    /**
     * The five builder dishes. Each group is a step, in the order the dish is
     * built; each option is [English, Arabic, price change, picture, top half].
     *
     * @return list<array{en: string, ar: string, desc_en: string, desc_ar: string, price: int, prep: int, kcal: int, scene: BuilderScene, art: string, groups: list<array{en: string, ar: string, min: int, max: int, options: list<array{0: string, 1: string, 2: int, 3: string, 4?: string}>}>}>
     */
    public static function dishes(): array
    {
        return [
            [
                'en' => 'Build Your Pizza', 'ar' => 'اصنع البيتزا',
                'desc_en' => 'Stone-baked 12-inch pizza: your crust, your sauce, your toppings.',
                'desc_ar' => 'بيتزا ١٢ إنش مخبوزة على الحجر: العجينة والصوص والإضافات على ذوقك.',
                'price' => 2900, 'prep' => 14, 'kcal' => 980, 'scene' => BuilderScene::Board, 'art' => 'pizza',
                'groups' => [
                    ['en' => 'Crust', 'ar' => 'العجينة', 'min' => 1, 'max' => 1, 'options' => [
                        ['Classic hand-stretched', 'كلاسيكية مفرودة باليد', 0, 'crust-classic'],
                        ['Thin & crispy', 'رقيقة ومقرمشة', 0, 'crust-thin'],
                        ['Wholewheat', 'قمح كامل', 300, 'crust-wholewheat'],
                    ]],
                    ['en' => 'Sauce', 'ar' => 'الصوص', 'min' => 1, 'max' => 1, 'options' => [
                        ['San Marzano tomato', 'طماطم سان مارزانو', 0, 'sauce-tomato'],
                        ['White garlic cream', 'كريمة الثوم البيضاء', 200, 'sauce-white'],
                        ['Basil pesto', 'بيستو الريحان', 300, 'sauce-pesto'],
                        ['Smoky barbecue', 'باربكيو مدخن', 200, 'sauce-bbq'],
                    ]],
                    ['en' => 'Cheese', 'ar' => 'الجبن', 'min' => 1, 'max' => 1, 'options' => [
                        ['Fresh mozzarella', 'موزاريلا طازجة', 0, 'cheese-mozzarella'],
                        ['Four cheese', 'أربعة أجبان', 500, 'cheese-four'],
                    ]],
                    ['en' => 'Toppings', 'ar' => 'الإضافات', 'min' => 0, 'max' => 6, 'options' => [
                        ['Beef pepperoni', 'ببروني لحم', 500, 'pepperoni'],
                        ['Mushrooms', 'فطر', 300, 'mushrooms'],
                        ['Black olives', 'زيتون أسود', 200, 'olives'],
                        ['Green peppers', 'فلفل أخضر', 200, 'green-peppers'],
                        ['Red onion', 'بصل أحمر', 200, 'red-onion'],
                        ['Cherry tomatoes', 'طماطم كرزية', 300, 'cherry-tomatoes'],
                        ['Grilled chicken', 'دجاج مشوي', 600, 'chicken'],
                        ['Jalapeños', 'هالابينو', 200, 'jalapenos'],
                        ['Sweetcorn', 'ذرة حلوة', 200, 'sweetcorn'],
                        ['Fresh basil', 'ريحان طازج', 100, 'basil'],
                    ]],
                ],
            ],
            [
                'en' => 'Build Your Burger', 'ar' => 'اصنع البرجر',
                'desc_en' => 'Stacked to order, from the bun up: pick every layer.',
                'desc_ar' => 'يُركّب عند الطلب من الخبز إلى الأعلى: اختر كل طبقة.',
                'price' => 3200, 'prep' => 12, 'kcal' => 860, 'scene' => BuilderScene::Stack, 'art' => 'burger',
                'groups' => [
                    ['en' => 'Bun', 'ar' => 'الخبز', 'min' => 1, 'max' => 1, 'options' => [
                        ['Toasted sesame', 'سمسم محمّص', 0, 'bun-sesame-bottom', 'bun-sesame-top'],
                        ['Brioche', 'بريوش', 300, 'bun-brioche-bottom', 'bun-brioche-top'],
                        ['Potato bun', 'خبز البطاطس', 200, 'bun-potato-bottom', 'bun-potato-top'],
                        ['Lettuce wrap', 'ملفوف بالخس', 0, 'lettuce-wrap-bottom', 'lettuce-wrap-top'],
                    ]],
                    ['en' => 'Patty', 'ar' => 'القطعة', 'min' => 1, 'max' => 1, 'options' => [
                        ['Angus beef', 'لحم أنغوس', 0, 'patty-beef'],
                        ['Crispy chicken', 'دجاج مقرمش', 0, 'patty-chicken'],
                        ['Veggie', 'نباتي', 0, 'patty-veggie'],
                    ]],
                    ['en' => 'Cheese', 'ar' => 'الجبن', 'min' => 0, 'max' => 2, 'options' => [
                        ['Aged cheddar', 'شيدر معتّق', 300, 'cheese-cheddar'],
                        ['Swiss', 'سويسري', 400, 'cheese-swiss'],
                    ]],
                    ['en' => 'Toppings', 'ar' => 'الإضافات', 'min' => 0, 'max' => 6, 'options' => [
                        ['Caramelised onions', 'بصل مكرمل', 300, 'caramelised-onions'],
                        ['Beef bacon', 'بيكون لحم', 500, 'bacon'],
                        ['Fried egg', 'بيض مقلي', 400, 'fried-egg'],
                        ['Pickles', 'مخلل', 0, 'pickles'],
                        ['Red onion', 'بصل أحمر', 0, 'red-onion'],
                        ['Jalapeños', 'هالابينو', 200, 'jalapenos'],
                        ['Tomato', 'طماطم', 0, 'tomato'],
                        ['Lettuce', 'خس', 0, 'lettuce'],
                    ]],
                    ['en' => 'Sauce', 'ar' => 'الصوص', 'min' => 0, 'max' => 2, 'options' => [
                        ['House special', 'صوص البيت', 0, 'sauce-special'],
                        ['Ketchup', 'كاتشب', 0, 'sauce-ketchup'],
                        ['Garlic mayo', 'مايونيز بالثوم', 0, 'sauce-mayo'],
                        ['Smoky barbecue', 'باربكيو مدخن', 0, 'sauce-bbq'],
                    ]],
                ],
            ],
            [
                'en' => 'Build Your Pasta', 'ar' => 'اصنع الباستا',
                'desc_en' => 'Fresh pasta tossed to order with the sauce and extras you choose.',
                'desc_ar' => 'باستا طازجة تُقلّب عند الطلب مع الصوص والإضافات التي تختارها.',
                'price' => 3400, 'prep' => 13, 'kcal' => 790, 'scene' => BuilderScene::Bowl, 'art' => 'pasta',
                'groups' => [
                    ['en' => 'Pasta', 'ar' => 'نوع الباستا', 'min' => 1, 'max' => 1, 'options' => [
                        ['Spaghetti', 'سباغيتي', 0, 'spaghetti'],
                        ['Penne', 'بيني', 0, 'penne'],
                        ['Fusilli', 'فوسيلي', 0, 'fusilli'],
                    ]],
                    ['en' => 'Sauce', 'ar' => 'الصوص', 'min' => 1, 'max' => 1, 'options' => [
                        ['Pomodoro', 'بومودورو', 0, 'sauce-tomato'],
                        ['Alfredo', 'ألفريدو', 300, 'sauce-alfredo'],
                        ['Basil pesto', 'بيستو الريحان', 300, 'sauce-pesto'],
                        ['Arrabbiata', 'أرابياتا', 0, 'sauce-arrabbiata'],
                    ]],
                    ['en' => 'Protein', 'ar' => 'البروتين', 'min' => 0, 'max' => 1, 'options' => [
                        ['Grilled chicken', 'دجاج مشوي', 600, 'chicken'],
                        ['Garlic shrimp', 'روبيان بالثوم', 900, 'shrimp'],
                        ['Beef meatballs', 'كرات لحم', 700, 'meatballs'],
                    ]],
                    ['en' => 'Finish', 'ar' => 'اللمسة الأخيرة', 'min' => 0, 'max' => 5, 'options' => [
                        ['Mushrooms', 'فطر', 300, 'mushrooms'],
                        ['Cherry tomatoes', 'طماطم كرزية', 200, 'cherry-tomatoes'],
                        ['Shaved parmesan', 'بارميزان مبشور', 300, 'parmesan'],
                        ['Fresh basil', 'ريحان طازج', 100, 'basil'],
                        ['Chili flakes', 'رقائق الفلفل الحار', 0, 'chili-flakes'],
                    ]],
                ],
            ],
            [
                'en' => 'Build Your Tacos', 'ar' => 'اصنع التاكو',
                'desc_en' => 'Three street tacos on warm tortillas, filled and topped your way.',
                'desc_ar' => 'ثلاث تاكو على خبز تورتيا دافئ، بالحشوة والإضافات التي تحبها.',
                'price' => 3100, 'prep' => 11, 'kcal' => 720, 'scene' => BuilderScene::Plate, 'art' => 'tacos',
                'groups' => [
                    ['en' => 'Tortilla', 'ar' => 'التورتيا', 'min' => 1, 'max' => 1, 'options' => [
                        ['Corn', 'ذرة', 0, 'tortilla-corn'],
                        ['Flour', 'قمح', 0, 'tortilla-flour'],
                    ]],
                    ['en' => 'Filling', 'ar' => 'الحشوة', 'min' => 1, 'max' => 1, 'options' => [
                        ['Slow-cooked beef', 'لحم مطهو ببطء', 0, 'beef'],
                        ['Chipotle chicken', 'دجاج بالتشيبوتلي', 0, 'chicken'],
                        ['Garlic shrimp', 'روبيان بالثوم', 500, 'shrimp'],
                        ['Black beans', 'فاصولياء سوداء', 0, 'beans'],
                    ]],
                    ['en' => 'Toppings', 'ar' => 'الإضافات', 'min' => 0, 'max' => 4, 'options' => [
                        ['Shredded lettuce', 'خس مقطّع', 0, 'lettuce'],
                        ['Pico de gallo', 'بيكو دي غايو', 0, 'pico'],
                        ['Onion & cilantro', 'بصل وكزبرة', 0, 'onion-cilantro'],
                        ['Cheddar', 'شيدر', 300, 'cheese'],
                        ['Guacamole', 'غواكامولي', 500, 'guacamole'],
                        ['Jalapeños', 'هالابينو', 200, 'jalapenos'],
                    ]],
                    ['en' => 'Salsa', 'ar' => 'الصلصة', 'min' => 0, 'max' => 2, 'options' => [
                        ['Salsa roja', 'صلصة حمراء', 0, 'salsa-roja'],
                        ['Salsa verde', 'صلصة خضراء', 0, 'salsa-verde'],
                        ['Lime crema', 'كريمة الليمون', 200, 'crema'],
                    ]],
                ],
            ],
            [
                'en' => 'Build Your Salad', 'ar' => 'اصنع السلطة',
                'desc_en' => 'A big bowl of crisp greens with the protein, toppings and dressing you pick.',
                'desc_ar' => 'وعاء كبير من الخضار المقرمشة مع البروتين والإضافات والصلصة التي تختارها.',
                'price' => 2800, 'prep' => 8, 'kcal' => 520, 'scene' => BuilderScene::Bowl, 'art' => 'salad',
                'groups' => [
                    ['en' => 'Greens', 'ar' => 'الخضار', 'min' => 1, 'max' => 2, 'options' => [
                        ['Romaine', 'خس روماني', 0, 'romaine'],
                        ['Mixed greens', 'خضار مشكّلة', 0, 'mixed-greens'],
                        ['Baby spinach', 'سبانخ صغيرة', 0, 'spinach'],
                        ['Kale', 'كرنب أجعد', 200, 'kale'],
                    ]],
                    ['en' => 'Protein', 'ar' => 'البروتين', 'min' => 0, 'max' => 1, 'options' => [
                        ['Grilled chicken', 'دجاج مشوي', 700, 'chicken'],
                        ['Roasted salmon', 'سلمون مشوي', 1200, 'salmon'],
                        ['Falafel', 'فلافل', 500, 'falafel'],
                        ['Boiled egg', 'بيض مسلوق', 400, 'egg'],
                    ]],
                    ['en' => 'Toppings', 'ar' => 'الإضافات', 'min' => 0, 'max' => 6, 'options' => [
                        ['Tomato', 'طماطم', 0, 'tomato'],
                        ['Cucumber', 'خيار', 0, 'cucumber'],
                        ['Sweetcorn', 'ذرة حلوة', 0, 'corn'],
                        ['Chickpeas', 'حمص', 0, 'chickpeas'],
                        ['Red onion', 'بصل أحمر', 0, 'red-onion'],
                        ['Kalamata olives', 'زيتون كالاماتا', 200, 'olives'],
                        ['Feta', 'جبن فيتا', 400, 'feta'],
                        ['Croutons', 'خبز محمّص', 200, 'croutons'],
                        ['Avocado', 'أفوكادو', 600, 'avocado'],
                    ]],
                    ['en' => 'Dressing', 'ar' => 'الصلصة', 'min' => 1, 'max' => 1, 'options' => [
                        ['Caesar', 'سيزر', 0, 'dressing-caesar'],
                        ['Balsamic', 'بلسميك', 0, 'dressing-balsamic'],
                        ['Lemon tahini', 'طحينة بالليمون', 0, 'dressing-tahini'],
                    ]],
                ],
            ],
        ];
    }

    /** Copies a picture onto the public disk and returns its path there. */
    private function publish(string $file): string
    {
        $path = 'demo/builder/'.$file;
        $disk = Storage::disk('public');
        $source = __DIR__.'/builder/'.$file;
        if (! $disk->exists($path) || $disk->size($path) !== filesize($source)) {
            $disk->put($path, (string) file_get_contents($source));
        }

        return $path;
    }
}
