<?php

return [
    'status' => [
        'placed' => 'Order placed',
        'pending_acceptance' => 'Waiting for the restaurant',
        'accepted' => 'Accepted',
        'preparing' => 'Being prepared',
        'ready' => 'Ready',
        'driver_assigned' => 'Driver on the way to the restaurant',
        'driver_at_branch' => 'Driver at the restaurant',
        'picked_up' => 'Picked up',
        'on_the_way' => 'On the way',
        'arrived' => 'Driver has arrived',
        'delivered' => 'Delivered',
        'rejected' => 'Declined by the restaurant',
        'cancelled_by_customer' => 'Cancelled',
        'cancelled_by_branch' => 'Cancelled by the restaurant',
        'not_accepted' => 'The restaurant couldn’t confirm it in time',
        'failed_delivery' => 'Delivery failed',
        'refunded' => 'Refunded',
    ],

    'saved_address_label' => 'Home',

    'unavailable' => [
        'outside_zone' => 'We don’t deliver to this address yet.',
        'closed' => 'Closed now. Opens at :time.',
        'closed_today' => 'Closed now.',
        'paused' => 'Not taking orders right now. Back at :time.',
        'items' => 'Not available right now: :items.',
        // A dish HQ keeps to some order types ("Fries is for delivery and pickup only.").
        'order_types' => ':item is for :types only.',
        'type_and' => ' and ',
        'for_type' => [
            'delivery' => 'delivery',
            'pickup' => 'pickup',
            'drive_thru' => 'drive-thru',
        ],
        'overloaded' => 'Very busy right now. Please try again in a few minutes.',
        'branch_inactive' => 'This branch isn’t taking orders.',
        'min_order' => 'The minimum for delivery is :amount.',
    ],

    'cart' => [
        'product_missing' => 'This item is no longer on the menu.',
        'option_invalid' => 'One of the choices is no longer offered.',
        'option_duplicate' => 'Each choice can be picked once.',
        'group_min' => 'Choose at least :min for “:group”.',
        'group_max' => 'Choose at most :max for “:group”.',
        'empty' => 'Your cart is empty.',
    ],

    'coupon' => [
        'invalid' => 'This code isn’t valid.',
        'expired' => 'This code has expired.',
        'not_started' => 'This code isn’t active yet.',
        'used_up' => 'This code has been fully used.',
        'already_used' => 'You’ve already used this code.',
        'wrong_brand' => 'This code is for another restaurant.',
        'min_subtotal' => 'Add :amount more to use this code.',
        'wrong_branch' => 'This code is for another branch of this restaurant.',
        'sign_in' => 'Sign in to use this code.',
        'first_order_only' => 'This code is for your first order only.',
        'delivery_only' => 'This code is for delivery orders.',
        'no_items' => 'None of the items in your cart qualify for this code.',
        'bogo_needs_two' => 'Add one more qualifying item to get one free.',
    ],

    'payment' => [
        'card_unavailable' => 'Card payment isn’t available yet. Please pay cash.',
        'failed' => 'The payment didn’t go through. Please try another way.',
    ],

    'errors' => [
        'idempotency_mismatch' => 'This request was already sent with different details.',
        'cannot_cancel' => 'The restaurant has already started on this order, so it can’t be cancelled here.',
        'transition' => 'An order that is “:from” can’t become “:to”.',
        'delivery_only' => 'Only delivery orders can be “:to”.',
        'pickup_only' => 'Only pickup orders are handed over at the counter.',
        'not_paid' => 'Nothing was paid, so there is nothing to refund.',
        'staff_status' => 'The restaurant can’t set this status.',
        'trip_not_ready' => 'Order :code is on the same trip and isn’t ready yet.',
    ],

    'drive_thru' => [
        'lane' => 'Lane :number',
        'unavailable' => 'This branch has no drive-thru. Choose pickup or another branch.',
        'car_needed' => 'Tell us your car (plate and colour) so we can bring your order to it.',
        'pick_lane' => 'Which lane are you in?',
        'pickup_time_unavailable' => 'That pickup time isn’t available. Pick another one.',
        'no_such_lane' => 'This branch has no such lane.',
        'not_drive_thru' => 'This is not a drive-thru order.',
        'order_closed' => 'This order is already closed.',
    ],
];
