<?php

use App\Domain\Orders\Models\Order;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.debug' => false]);
    $this->ar = ['Accept-Language' => 'ar-QA'];
});

it('says to wait, in the app’s language, when a code is asked for twice', function () {
    $body = ['phone' => '+97455512345', 'app' => 'customer'];
    $this->postJson('/api/v1/auth/otp/request', $body, $this->ar)->assertSuccessful();

    $response = $this->postJson('/api/v1/auth/otp/request', $body, $this->ar)->assertTooManyRequests();
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and($response->json('message'))->toStartWith('محاولات كثيرة. حاول مرة أخرى بعد ')
        ->and($response->headers->get('X-RateLimit-Limit'))->not->toBeNull();

    expect($this->postJson('/api/v1/auth/otp/request', $body, ['Accept-Language' => 'en'])->assertTooManyRequests()->json('message'))
        ->toMatch('/^Too many tries\. Please try again in \d+ seconds?\.$/');
});

it('counts the wait in proper Arabic, and says "later" for a long one', function (int $seconds, string $message) {
    Route::middleware('api')->get('api/t/wait', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => $seconds]));

    $this->getJson('/api/t/wait', $this->ar)->assertTooManyRequests()
        ->assertHeader('Retry-After', (string) $seconds)
        ->assertJsonPath('message', $message);
})->with([
    [1, 'محاولات كثيرة. حاول مرة أخرى بعد ثانية.'],
    [2, 'محاولات كثيرة. حاول مرة أخرى بعد ثانيتين.'],
    [7, 'محاولات كثيرة. حاول مرة أخرى بعد 7 ثوانٍ.'],
    [45, 'محاولات كثيرة. حاول مرة أخرى بعد 45 ثانية.'],
    [1800, 'محاولات كثيرة. حاول مرة أخرى لاحقًا.'],
]);

it('answers what is missing without naming models or routes', function (string $locale, string $message) {
    $kit = OrderKit::build();
    $headers = ['Accept-Language' => $locale];

    $order = $this->actingAsApp($kit->customer, 'customer')->getJson('/api/v1/orders/NOPE42', $headers)
        ->assertNotFound()->assertExactJson(['message' => $message]);
    expect($order->getContent())->not->toContain('Domain');

    $this->getJson('/api/v1/no-such-thing', $headers)->assertNotFound()->assertJsonPath('message', $message);

    $kit->north->forceFill(['is_active' => false])->save();
    $this->getJson("/api/v1/branches/{$kit->north->id}/menu", $headers)->assertNotFound()->assertJsonPath('message', $message);
})->with([
    ['ar', 'لم نجد ما تبحث عنه. ربما تمت إزالته.'],
    ['en', 'We couldn’t find this. It may have been removed.'],
]);

it('apologises for a fault and keeps the reason to itself', function () {
    Route::middleware('api')->get('api/t/fault', fn () => throw new RuntimeException('SQLSTATE secret'));

    $this->getJson('/api/t/fault', $this->ar)->assertInternalServerError()
        ->assertExactJson(['message' => 'حدث خطأ من جهتنا. حاول مرة أخرى بعد قليل.']);

    // Developers still read the real one.
    config(['app.debug' => true]);
    $this->getJson('/api/t/fault', $this->ar)->assertInternalServerError()->assertJsonPath('message', 'SQLSTATE secret');
});

it('puts the other framework refusals in the app’s language', function (Closure $fail, int $status, string $message) {
    Route::middleware('api')->get('api/t/refusal', $fail);

    $this->getJson('/api/t/refusal', $this->ar)->assertStatus($status)->assertJsonPath('message', $message);
})->with([
    'not allowed' => [fn () => throw new AuthorizationException, 403, 'لا تملك صلاحية الوصول إلى هذا.'],
    'forbidden' => [fn () => abort(403), 403, 'لا تملك صلاحية الوصول إلى هذا.'],
    'too large' => [fn () => throw new PostTooLargeException('The POST data is too large.'), 413, 'الملف أكبر من أن يُرسل.'],
    'updating' => [fn () => abort(503, 'Service Unavailable'), 503, 'نحدّث التطبيق الآن. حاول مرة أخرى بعد دقائق.'],
]);

it('keeps the refusals that say why', function () {
    $kit = OrderKit::build();

    $this->actingAsApp($kit->northStaff, 'restaurant')->getJson('/api/v1/me/rewards', $this->ar)
        ->assertForbidden()->assertJsonPath('message', __('customer.errors.wrong_app', [], 'ar'));

    Route::middleware('api')->get('api/t/own-text', fn () => abort(404, 'هذا العرض انتهى.'));
    $this->getJson('/api/t/own-text', $this->ar)->assertNotFound()->assertJsonPath('message', 'هذا العرض انتهى.');
});

it('leaves pages outside the API alone', function () {
    Route::post('t/page', fn () => throw new ThrottleRequestsException('Too Many Attempts.'));

    $this->postJson('/t/page', [], $this->ar)->assertTooManyRequests()->assertJsonPath('message', 'Too Many Attempts.');
});

it('explains a wrong field in Arabic, by its name', function () {
    $kit = OrderKit::build();
    $response = $this->actingAsApp($kit->customer, 'customer')
        ->postJson('/api/v1/me/addresses', ['phone' => 'call me', ...OrderKit::HOME, 'zone' => str_repeat('9', 11)], $this->ar)
        ->assertUnprocessable()
        ->assertJsonPath('errors.label.0', 'حقل اسم العنوان مطلوب.')
        ->assertJsonPath('errors.phone.0', 'أدخل رقم هاتف صحيحًا، بالأرقام فقط.')
        ->assertJsonPath('errors.zone.0', 'طول المنطقة يجب ألا يزيد على 10 حرفًا.');
    expect($response->json('message'))->toBe('حقل اسم العنوان مطلوب. (وأخطاء أخرى: 2)');

    // Fields inside a list and an object have names too.
    $cart = $kit->delivery(['address' => ['phone' => '12']]);
    $cart['items'][0]['quantity'] = 0;
    $errors = $this->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $cart, $this->ar)->assertUnprocessable()->json('errors');
    expect($errors['items.0.quantity'][0])->toBe('حقل الكمية يجب ألا يقل عن 1.')
        ->and($errors['address.phone'][0])->toBe('أدخل رقم هاتف صحيحًا، بالأرقام فقط.');
});

it('has every rule the framework knows in Arabic, and the same words in both languages', function () {
    $framework = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
    unset($framework['custom'], $framework['attributes']);
    $ar = require lang_path('ar/validation.php');
    $en = require lang_path('en/validation.php');
    $flat = fn (array $words): array => collect(array_keys(Arr::dot($words)))->sort()->values()->all();

    expect(array_values(array_diff($flat($framework), $flat($ar))))->toBe([])
        ->and($flat(Arr::only($ar, ['custom', 'values', 'attributes'])))->toBe($flat($en))
        ->and($flat(require lang_path('ar/errors.php')))->toBe($flat(require lang_path('en/errors.php')));

    // Every value a message needs is still in the Arabic sentence, and nothing it never gets.
    foreach (Arr::dot($framework) as $rule => $text) {
        preg_match_all('/:[a-z]+/', $text, $wanted);
        preg_match_all('/:[a-z]+/', Arr::dot($ar)[$rule], $given);
        expect(array_values(array_diff($given[0], $wanted[0])))->toBe([], $rule);
    }
});

it('takes a phone typed with dashes, brackets or Arabic digits', function (string $typed, string $kept) {
    $kit = OrderKit::build();

    $this->actingAsApp($kit->customer, 'customer')
        ->postJson('/api/v1/me/addresses', ['label' => 'Home', ...OrderKit::HOME, 'phone' => $typed])
        ->assertCreated()->assertJsonPath('data.phone', $kept);

    $order = $this->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $kit->delivery(['address' => ['building' => '7', 'phone' => $typed]]))->assertCreated();
    expect(Order::query()->where('code', $order->json('data.code'))->sole()->delivery_address['phone'] ?? null)->toBe($kept);
})->with([
    ['5512-3456', '55123456'],
    ['(+974) 5512.3456', '+97455123456'],
    ['٥٥١٢ ٣٤٥٦', '55123456'],
    ['+974 5512 3456', '+974 5512 3456'],
]);

it('refuses a phone field that is not one number', function (string $typed) {
    $kit = OrderKit::build();

    $this->actingAsApp($kit->customer, 'customer')
        ->postJson('/api/v1/me/addresses', ['label' => 'Home', ...OrderKit::HOME, 'phone' => $typed])
        ->assertUnprocessable()->assertJsonPath('errors.phone.0', 'Enter a valid phone number, digits only.');
})->with(['call me', '55123456/44123456', '5512-3456 4412-3456', '12-34']);
