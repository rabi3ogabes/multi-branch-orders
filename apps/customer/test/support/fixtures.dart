/// Contract-shaped JSON (Phase 5 §2) shared by the tests.
library;

import 'package:customer/src/data/models.dart';

Map<String, Object?> brandJson({int id = 1, String slug = 'burger-house', String name = 'Burger House'}) => {
  'id': id,
  'slug': slug,
  'name': name,
  'tagline': 'Smash burgers',
  'logo_url': 'https://cdn.test/logo.png',
  'cover_url': null,
  'colors': {'primary': '#C8102E'},
};

Map<String, Object?> menuJson() => {
  'branch_id': 3,
  'brand_id': 1,
  'locale': 'en',
  'currency': 'SAR',
  'version': 7,
  'generated_at': '2026-12-17T10:00:00Z',
  'categories': [
    {
      'id': 11,
      'name': 'Burgers',
      'products': [
        {
          'id': 10,
          'name': 'Classic Burger',
          'description': 'Beef, cheese, pickles',
          'image_url': null,
          'price': 2500,
          'base_price': 2500,
          'prep_minutes': 12,
          'calories': 640,
          'is_featured': true,
          'is_available': true,
          'available_again_at': null,
          'option_groups': [
            {
              'id': 1,
              'name': 'Size',
              'min': 1,
              'max': 1,
              'required': true,
              'options': [
                {'id': 4, 'name': 'Regular', 'price_delta': 0, 'is_default': true, 'is_available': true},
                {'id': 5, 'name': 'Large', 'price_delta': 500, 'is_default': false, 'is_available': true},
              ],
            },
            {
              'id': 2,
              'name': 'Extras',
              'min': 0,
              'max': 3,
              'required': false,
              'options': [
                {'id': 7, 'name': 'Cheese', 'price_delta': 300, 'is_default': false, 'is_available': true},
                {'id': 8, 'name': 'Bacon', 'price_delta': 400, 'is_default': false, 'is_available': false},
              ],
            },
          ],
        },
        {
          'id': 12,
          'name': 'Truffle Fries',
          'description': null,
          'image_url': null,
          'price': 1500,
          'prep_minutes': 6,
          'is_available': false,
          'option_groups': <Object?>[],
        },
      ],
    },
  ],
};

Map<String, Object?> storefrontJson({int brandId = 1, String slug = 'burger-house', String name = 'Burger House'}) => {
  'brand': brandJson(id: brandId, slug: slug, name: name),
  'branch': {
    'id': 3,
    'name': 'Olaya',
    'status': 'open',
    'phone': '+966110000000',
    'location': {'lat': 24.71, 'lng': 46.67},
    'distance_km': 2.4,
    'opens_at': null,
  },
  'delivery': {'available': true, 'eta_min': 28, 'delivery_fee': 900, 'min_order': 3000},
  'pickup': {'available': true, 'prep_min': 15},
  'currency': 'SAR',
  'menu': menuJson(),
};

Storefront storefront({int brandId = 1, String slug = 'burger-house', String name = 'Burger House'}) =>
    Storefront.fromJson(storefrontJson(brandId: brandId, slug: slug, name: name));
