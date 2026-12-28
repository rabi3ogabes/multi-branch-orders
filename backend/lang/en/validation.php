<?php

// The rule texts come from Laravel (Illuminate/Translation/lang/en/validation.php), merged under
// this file. Here: how our fields are called in them, and the few that deserve their own sentence.
return [

    'custom' => [
        'phone' => [
            'regex' => 'Enter a valid phone number, digits only.',
        ],
        'address.phone' => [
            'regex' => 'Enter a valid phone number, digits only.',
        ],
        'code' => [
            'digits' => 'Enter the :digits digits of the code.',
        ],
        'lat' => [
            'required_if' => 'Choose where to deliver first.',
        ],
        'lng' => [
            'required_if' => 'Choose where to deliver first.',
        ],
        'reason' => [
            'required_if' => 'Choose a reason.',
        ],
        'photo' => [
            'required_if' => 'Take a photo first.',
            'uploaded' => 'The photo wasn’t sent. Please try again.',
        ],
        'otp' => [
            'required_if' => 'Enter the delivery code.',
        ],
    ],

    'values' => [
        'type' => [
            'delivery' => 'delivery',
            'pickup' => 'pickup',
            'drive_thru' => 'drive-thru',
        ],
    ],

    'attributes' => [
        // Sign-in and profile
        'phone' => 'phone number',
        'code' => 'code',
        'name' => 'name',
        'email' => 'email',
        'password' => 'password',
        'birthday' => 'birthday',
        'locale' => 'language',
        'device_name' => 'device name',
        'platform' => 'device type',
        // Addresses and cars
        'label' => 'address name',
        'lat' => 'location',
        'lng' => 'location',
        'zone' => 'zone',
        'street' => 'street',
        'building' => 'building',
        'floor' => 'floor',
        'apartment' => 'apartment',
        'directions' => 'directions',
        'car_plate' => 'car plate',
        'address' => 'address',
        'address_id' => 'address',
        'address.label' => 'address name',
        'address.zone' => 'zone',
        'address.street' => 'street',
        'address.building' => 'building',
        'address.floor' => 'floor',
        'address.apartment' => 'apartment',
        'address.directions' => 'directions',
        'address.phone' => 'phone number',
        'address.car_plate' => 'car plate',
        'plate' => 'plate number',
        'color' => 'colour',
        'make' => 'car make',
        'vehicle' => 'car',
        'vehicle_id' => 'car',
        'vehicle.plate' => 'plate number',
        'vehicle.color' => 'car colour',
        'vehicle.make' => 'car make',
        // Orders
        'brand_id' => 'restaurant',
        'branch_id' => 'branch',
        'type' => 'type',
        'items' => 'cart',
        'items.*.product_id' => 'item',
        'items.*.quantity' => 'quantity',
        'items.*.option_ids' => 'choices',
        'items.*.option_ids.*' => 'choice',
        'items.*.notes' => 'item note',
        'payment_method' => 'payment method',
        'coupon_code' => 'coupon code',
        'referral_code' => 'friend’s code',
        'points' => 'points',
        'notes' => 'notes',
        'start' => 'start time',
        'pickup_at' => 'pickup time',
        // Ratings
        'food_stars' => 'food rating',
        'delivery_stars' => 'delivery rating',
        'comment' => 'comment',
        // Branch and driver
        'status' => 'status',
        'reason' => 'reason',
        'prep_minutes' => 'preparation time',
        'minutes' => 'minutes',
        'driver_id' => 'driver',
        'available' => 'availability',
        'until' => 'until',
        'from' => 'start date',
        'to' => 'end date',
        'date' => 'date',
        'q' => 'search',
        'method' => 'delivery proof',
        'otp' => 'delivery code',
        'photo' => 'photo',
        'cash_collected' => 'cash collected',
        'order_codes' => 'orders',
        'order_codes.*' => 'order',
        'note' => 'note',
    ],

];
