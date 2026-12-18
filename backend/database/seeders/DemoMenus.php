<?php

namespace Database\Seeders;

/**
 * Demo brands, branches and menus. Branches are in Doha and Lusail. Prices are in dirhams (2900 = QAR 29.00).
 */
final class DemoMenus
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function brands(): array
    {
        return [self::burgerHouse(), self::pizzaRoma(), self::sushiKumo()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function burgerHouse(): array
    {
        $size = ['en' => 'Make it a meal', 'ar' => 'حوّلها لوجبة', 'min' => 1, 'max' => 1, 'options' => [
            ['Burger only', 'برجر فقط', 0], ['Meal with fries & drink', 'وجبة مع بطاطس ومشروب', 1200], ['Large meal', 'وجبة كبيرة', 1700],
        ]];
        $extras = ['en' => 'Extras', 'ar' => 'إضافات', 'min' => 0, 'max' => 4, 'options' => [
            ['Extra cheese', 'جبن إضافي', 300], ['Beef bacon', 'بيكون لحم', 500], ['Jalapeños', 'هالابينو', 200], ['Caramelised onions', 'بصل مكرمل', 300],
        ]];
        $remove = ['en' => 'Leave out', 'ar' => 'بدون', 'min' => 0, 'max' => 3, 'options' => [
            ['No onions', 'بدون بصل', 0], ['No pickles', 'بدون مخلل', 0], ['No sauce', 'بدون صوص', 0],
        ]];
        $drinkSize = ['en' => 'Size', 'ar' => 'الحجم', 'min' => 1, 'max' => 1, 'options' => [
            ['Regular', 'عادي', 0], ['Large', 'كبير', 300],
        ]];

        return [
            'slug' => 'burger-house',
            'name_en' => 'Burger House', 'name_ar' => 'برجر هاوس',
            'tagline_en' => 'Smashed to order, since day one.', 'tagline_ar' => 'برجر يُحضّر لحظة طلبك.',
            'colors' => ['primary' => '#C8102E', 'secondary' => '#1B1B1B'],
            'hours' => [
                'sat' => [['12:00', '02:00']], 'sun' => [['12:00', '01:00']], 'mon' => [['12:00', '01:00']],
                'tue' => [['12:00', '01:00']], 'wed' => [['12:00', '01:00']], 'thu' => [['12:00', '02:00']],
                'fri' => [['13:30', '02:00']],
            ],
            'branches' => [
                ['slug' => 'burger-house-west-bay', 'name_en' => 'West Bay', 'name_ar' => 'الخليج الغربي', 'address_en' => 'Diplomatic St, West Bay, Doha', 'address_ar' => 'شارع الدبلوماسي، الخليج الغربي، الدوحة', 'phone' => '+97444000101', 'lat' => 25.3215, 'lng' => 51.5280, 'radius_km' => 5.5, 'seed' => 1, 'auto_accept' => true, 'capacity' => 16],
                ['slug' => 'burger-house-lusail', 'name_en' => 'Lusail', 'name_ar' => 'لوسيل', 'address_en' => 'Marina Promenade, Lusail', 'address_ar' => 'ممشى المارينا، لوسيل', 'phone' => '+97444000102', 'lat' => 25.4110, 'lng' => 51.5000, 'radius_km' => 6.0, 'seed' => 2, 'auto_accept' => false, 'capacity' => 12],
            ],
            'menu' => [
                'Signature burgers|برجر المميز' => [
                    ['en' => 'Classic Smash', 'ar' => 'سماش كلاسيك', 'desc_en' => 'Two smashed beef patties, American cheese, house sauce, pickles.', 'desc_ar' => 'قطعتا لحم مضغوطة، جبن أمريكي، صوص البيت، مخلل.', 'price' => 2900, 'prep' => 9, 'kcal' => 720, 'featured' => true, 'groups' => [$size, $extras, $remove]],
                    ['en' => 'Truffle Mushroom', 'ar' => 'ترافل ماشروم', 'desc_en' => 'Beef patty, sautéed mushrooms, Swiss cheese, truffle mayo.', 'desc_ar' => 'لحم بقري، فطر مشوح، جبن سويسري، مايونيز الكمأة.', 'featured' => true, 'price' => 3600, 'prep' => 11, 'kcal' => 810, 'groups' => [$size, $extras, $remove]],
                    ['en' => 'Smoky BBQ', 'ar' => 'باربكيو مدخن', 'desc_en' => 'Beef patty, beef bacon, onion rings, smoky barbecue sauce.', 'desc_ar' => 'لحم بقري، بيكون لحم، حلقات بصل، صوص باربكيو مدخن.', 'price' => 3400, 'prep' => 11, 'kcal' => 880, 'groups' => [$size, $extras, $remove]],
                    ['en' => 'Crispy Chicken', 'ar' => 'دجاج مقرمش', 'desc_en' => 'Buttermilk fried chicken, slaw, spicy mayo.', 'desc_ar' => 'دجاج مقلي بالحليب، سلطة كرنب، مايونيز حار.', 'price' => 2700, 'prep' => 10, 'kcal' => 690, 'groups' => [$size, $remove]],
                ],
                'Sides|الأطباق الجانبية' => [
                    ['en' => 'Skin-on Fries', 'ar' => 'بطاطس بالقشر', 'price' => 900, 'prep' => 5, 'kcal' => 380],
                    ['en' => 'Cheese Fries', 'ar' => 'بطاطس بالجبن', 'featured' => true, 'price' => 1400, 'prep' => 6, 'kcal' => 540],
                    ['en' => 'Onion Rings', 'ar' => 'حلقات البصل', 'price' => 1200, 'prep' => 6, 'kcal' => 420],
                ],
                'Drinks|المشروبات' => [
                    ['en' => 'Fresh Lemon Mint', 'ar' => 'ليمون بالنعناع', 'price' => 1100, 'prep' => 3, 'groups' => [$drinkSize]],
                    ['en' => 'Soft Drink', 'ar' => 'مشروب غازي', 'price' => 600, 'prep' => 1, 'groups' => [$drinkSize]],
                    ['en' => 'Water', 'ar' => 'مياه', 'price' => 300, 'prep' => 1],
                ],
                'Desserts|الحلويات' => [
                    ['en' => 'Salted Caramel Shake', 'ar' => 'ميلك شيك كراميل مملح', 'featured' => true, 'price' => 1800, 'prep' => 4, 'kcal' => 610],
                    ['en' => 'Warm Brownie', 'ar' => 'براوني دافئ', 'price' => 1500, 'prep' => 4, 'kcal' => 480],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function pizzaRoma(): array
    {
        $size = ['en' => 'Size', 'ar' => 'الحجم', 'min' => 1, 'max' => 1, 'options' => [
            ['Medium 28 cm', 'وسط ٢٨ سم', 0], ['Large 34 cm', 'كبير ٣٤ سم', 1200],
        ]];
        $crust = ['en' => 'Crust', 'ar' => 'العجينة', 'min' => 1, 'max' => 1, 'options' => [
            ['Classic Neapolitan', 'نابولي كلاسيك', 0], ['Thin & crispy', 'رقيقة ومقرمشة', 0], ['Cheese-stuffed edge', 'أطراف محشوة بالجبن', 900],
        ]];
        $toppings = ['en' => 'Extra toppings', 'ar' => 'إضافات', 'min' => 0, 'max' => 5, 'options' => [
            ['Burrata', 'بوراتا', 1200], ['Beef pepperoni', 'بيبروني لحم', 800], ['Mushrooms', 'فطر', 500], ['Black olives', 'زيتون أسود', 400], ['Rocket', 'جرجير', 300],
        ]];

        return [
            'slug' => 'pizza-roma',
            'name_en' => 'Pizza Roma', 'name_ar' => 'بيتزا روما',
            'tagline_en' => 'Wood-fired, 72-hour dough.', 'tagline_ar' => 'عجينة ٧٢ ساعة في فرن الحطب.',
            'colors' => ['primary' => '#1F7A3F', 'secondary' => '#F4EBD9'],
            'hours' => array_fill_keys(['sat', 'sun', 'mon', 'tue', 'wed', 'thu'], [['11:30', '00:00']]) + ['fri' => [['13:30', '00:30']]],
            'branches' => [
                ['slug' => 'pizza-roma-the-pearl', 'name_en' => 'The Pearl', 'name_ar' => 'اللؤلؤة', 'address_en' => 'Porto Arabia, The Pearl-Qatar', 'address_ar' => 'بورتو أرابيا، اللؤلؤة-قطر', 'phone' => '+97444000201', 'lat' => 25.3690, 'lng' => 51.5510, 'radius_km' => 5.0, 'seed' => 3, 'auto_accept' => true, 'capacity' => 14],
                ['slug' => 'pizza-roma-al-sadd', 'name_en' => 'Al Sadd', 'name_ar' => 'السد', 'address_en' => 'Al Sadd St, Al Sadd, Doha', 'address_ar' => 'شارع السد، السد، الدوحة', 'phone' => '+97444000202', 'lat' => 25.2840, 'lng' => 51.5050, 'radius_km' => 6.5, 'seed' => 4, 'auto_accept' => false, 'capacity' => 10],
            ],
            'menu' => [
                'Wood-fired pizza|بيتزا فرن الحطب' => [
                    ['en' => 'Margherita', 'ar' => 'مارغريتا', 'desc_en' => 'San Marzano tomato, fior di latte, basil, olive oil.', 'desc_ar' => 'طماطم سان مارزانو، موزاريلا طازجة، ريحان، زيت زيتون.', 'price' => 3900, 'prep' => 12, 'kcal' => 820, 'featured' => true, 'groups' => [$size, $crust, $toppings]],
                    ['en' => 'Pepperoni', 'ar' => 'بيبروني', 'desc_en' => 'Beef pepperoni, mozzarella, chilli honey.', 'desc_ar' => 'بيبروني لحم، موزاريلا، عسل بالفلفل الحار.', 'featured' => true, 'price' => 4600, 'prep' => 12, 'kcal' => 960, 'groups' => [$size, $crust, $toppings]],
                    ['en' => 'Quattro Formaggi', 'ar' => 'أربعة أجبان', 'desc_en' => 'Mozzarella, gorgonzola, parmesan, ricotta.', 'desc_ar' => 'موزاريلا، غورغونزولا، بارميزان، ريكوتا.', 'price' => 4900, 'prep' => 13, 'kcal' => 1010, 'groups' => [$size, $crust, $toppings]],
                    ['en' => 'Vegetariana', 'ar' => 'خضار', 'desc_en' => 'Roasted peppers, aubergine, mushrooms, olives.', 'desc_ar' => 'فلفل مشوي، باذنجان، فطر، زيتون.', 'price' => 4200, 'prep' => 12, 'kcal' => 760, 'groups' => [$size, $crust, $toppings]],
                ],
                'Pasta|الباستا' => [
                    ['en' => 'Penne Arrabbiata', 'ar' => 'بيني أرابياتا', 'price' => 3400, 'prep' => 10, 'kcal' => 640],
                    ['en' => 'Fettuccine Alfredo', 'ar' => 'فيتوتشيني ألفريدو', 'price' => 3900, 'prep' => 11, 'kcal' => 890, 'groups' => [['en' => 'Add protein', 'ar' => 'أضف بروتين', 'min' => 0, 'max' => 1, 'options' => [['Grilled chicken', 'دجاج مشوي', 900], ['Shrimp', 'روبيان', 1400]]]]],
                ],
                'Starters|المقبلات' => [
                    ['en' => 'Garlic Knots', 'ar' => 'عقد الثوم', 'featured' => true, 'price' => 1600, 'prep' => 7, 'kcal' => 420],
                    ['en' => 'Burrata & Tomato', 'ar' => 'بوراتا وطماطم', 'price' => 3200, 'prep' => 5, 'kcal' => 380],
                    ['en' => 'Caesar Salad', 'ar' => 'سلطة سيزر', 'price' => 2600, 'prep' => 6, 'kcal' => 450],
                ],
                'Dolci|الحلويات' => [
                    ['en' => 'Tiramisu', 'ar' => 'تيراميسو', 'featured' => true, 'price' => 2200, 'prep' => 2, 'kcal' => 520],
                    ['en' => 'Pistachio Gelato', 'ar' => 'جيلاتو فستق', 'price' => 1800, 'prep' => 2, 'kcal' => 310],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function sushiKumo(): array
    {
        $pieces = ['en' => 'Pieces', 'ar' => 'عدد القطع', 'min' => 1, 'max' => 1, 'options' => [
            ['8 pieces', '٨ قطع', 0], ['12 pieces', '١٢ قطعة', 1400],
        ]];
        $sauce = ['en' => 'Sauces on the side', 'ar' => 'صوصات جانبية', 'min' => 0, 'max' => 3, 'options' => [
            ['Spicy mayo', 'مايونيز حار', 200], ['Eel sauce', 'صوص الأنقليس', 200], ['Ponzu', 'بونزو', 200],
        ]];
        $soy = ['en' => 'Soy sauce', 'ar' => 'صويا صوص', 'min' => 1, 'max' => 1, 'options' => [
            ['Regular', 'عادي', 0], ['Low sodium', 'قليل الملح', 0], ['Gluten free', 'خالٍ من الغلوتين', 100],
        ]];

        return [
            'slug' => 'sushi-kumo',
            'name_en' => 'Sushi Kumo', 'name_ar' => 'سوشي كومو',
            'tagline_en' => 'Rolled fresh, delivered cold.', 'tagline_ar' => 'يُلف طازجًا ويصلك باردًا.',
            'colors' => ['primary' => '#14213D', 'secondary' => '#E76F51'],
            // Split shift: lunch, then dinner past midnight.
            'hours' => array_fill_keys(['sat', 'sun', 'mon', 'tue', 'wed', 'thu'], [['13:00', '16:00'], ['18:30', '00:30']]) + ['fri' => [['18:30', '01:00']]],
            'branches' => [
                ['slug' => 'sushi-kumo-msheireb', 'name_en' => 'Msheireb', 'name_ar' => 'مشيرب', 'address_en' => 'Msheireb Downtown, Doha', 'address_ar' => 'مشيرب قلب الدوحة، الدوحة', 'phone' => '+97444000301', 'lat' => 25.2865, 'lng' => 51.5260, 'radius_km' => 5.5, 'seed' => 5, 'auto_accept' => false, 'capacity' => 8],
                ['slug' => 'sushi-kumo-al-waab', 'name_en' => 'Al Waab', 'name_ar' => 'الوعب', 'address_en' => 'Al Waab St, Al Waab, Doha', 'address_ar' => 'شارع الوعب، الوعب، الدوحة', 'phone' => '+97444000302', 'lat' => 25.2600, 'lng' => 51.4620, 'radius_km' => 4.5, 'seed' => 6, 'auto_accept' => false, 'capacity' => 8],
            ],
            'menu' => [
                'Signature rolls|اللفائف المميزة' => [
                    ['en' => 'Dragon Roll', 'ar' => 'دراغون رول', 'desc_en' => 'Tempura shrimp, avocado, eel sauce, sesame.', 'desc_ar' => 'روبيان تمبورا، أفوكادو، صوص الأنقليس، سمسم.', 'price' => 4800, 'prep' => 14, 'kcal' => 520, 'featured' => true, 'groups' => [$pieces, $sauce, $soy]],
                    ['en' => 'Spicy Salmon Crunch', 'ar' => 'سلمون حار مقرمش', 'desc_en' => 'Salmon, spicy mayo, cucumber, tempura flakes.', 'desc_ar' => 'سلمون، مايونيز حار، خيار، رقائق تمبورا.', 'featured' => true, 'price' => 4400, 'prep' => 12, 'kcal' => 470, 'groups' => [$pieces, $sauce, $soy]],
                    ['en' => 'Rainbow Roll', 'ar' => 'رينبو رول', 'desc_en' => 'Crab, cucumber, topped with salmon, tuna and avocado.', 'desc_ar' => 'كابوريا، خيار، مغطاة بالسلمون والتونة والأفوكادو.', 'price' => 5200, 'prep' => 15, 'kcal' => 490, 'groups' => [$pieces, $sauce, $soy]],
                    ['en' => 'Veggie Garden Roll', 'ar' => 'رول الخضار', 'price' => 3200, 'prep' => 10, 'kcal' => 330, 'groups' => [$pieces, $soy]],
                ],
                'Nigiri & sashimi|نيغيري وساشيمي' => [
                    ['en' => 'Salmon Nigiri (2)', 'ar' => 'نيغيري سلمون (٢)', 'price' => 2200, 'prep' => 6, 'groups' => [$soy]],
                    ['en' => 'Tuna Sashimi (5)', 'ar' => 'ساشيمي تونة (٥)', 'price' => 3800, 'prep' => 7, 'groups' => [$soy]],
                ],
                'Hot kitchen|المطبخ الساخن' => [
                    ['en' => 'Chicken Katsu Curry', 'ar' => 'كاري دجاج كاتسو', 'price' => 3900, 'prep' => 13, 'kcal' => 780],
                    ['en' => 'Edamame', 'ar' => 'إدامامي', 'featured' => true, 'price' => 1400, 'prep' => 4, 'kcal' => 190, 'groups' => [['en' => 'Seasoning', 'ar' => 'التتبيلة', 'min' => 1, 'max' => 1, 'options' => [['Sea salt', 'ملح البحر', 0], ['Spicy garlic', 'ثوم حار', 200]]]]],
                    ['en' => 'Miso Soup', 'ar' => 'شوربة ميسو', 'price' => 1200, 'prep' => 4, 'kcal' => 90],
                ],
                'Drinks|المشروبات' => [
                    ['en' => 'Iced Matcha Latte', 'ar' => 'ماتشا لاتيه مثلج', 'featured' => true, 'price' => 1900, 'prep' => 4],
                    ['en' => 'Yuzu Sparkling', 'ar' => 'يوزو فوار', 'price' => 1500, 'prep' => 2],
                ],
            ],
        ];
    }
}
