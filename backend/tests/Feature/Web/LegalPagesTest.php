<?php

it('serves the privacy policy in both languages with the retention the prune job enforces', function () {
    config(['platform.privacy.location_days' => 21, 'platform.privacy.proof_photo_days' => 60, 'platform.privacy.operator' => 'Dhawq Group', 'platform.privacy.contact_email' => 'privacy@example.com']);

    $this->get('/privacy?lang=en')->assertOk()
        ->assertHeader('Content-Language', 'en')
        ->assertSee('Privacy policy')
        ->assertSee('Dhawq Group runs')
        ->assertSee('Driver location history: 21 days.')
        ->assertSee('Delivery photos: 60 days after delivery.')
        ->assertSee('privacy@example.com')
        ->assertDontSee(':location_days');

    $this->get('/privacy?lang=ar')->assertOk()
        ->assertHeader('Content-Language', 'ar')
        ->assertSee('dir="rtl"', false)
        ->assertSee('سياسة الخصوصية')
        ->assertSee('21 يومًا');
});

it('explains account deletion and links both pages', function () {
    config(['platform.privacy.contact_email' => null]);

    $this->get('/account/delete?lang=en')->assertOk()
        ->assertSee('Delete your account')
        ->assertSee('Tap Delete account and confirm.')
        ->assertSee('href="/privacy?lang=en"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('message us on WhatsApp from the app');

    $this->get('/account/delete?lang=ar')->assertOk()->assertSee('حذف حسابك');
});

it('has the same keys in English and Arabic', function () {
    $keys = function (array $a, string $prefix = '') use (&$keys): array {
        $out = [];
        foreach ($a as $k => $v) {
            $out = [...$out, ...(is_array($v) && ! array_is_list($v) ? $keys($v, "{$prefix}{$k}.") : ["{$prefix}{$k}"])];
        }

        return $out;
    };

    expect($keys(require lang_path('ar/legal.php')))->toEqual($keys(require lang_path('en/legal.php')));
});
