<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\CustomerSignUp;
use App\Domain\Identity\Enums\Role;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Loyalty\Models\LoyaltyPartner;
use App\Domain\Loyalty\Partners\PartnerSignature;
use App\Filament\Resources\LoyaltyPartners\LoyaltyPartnerResource;
use App\Filament\Resources\LoyaltyPartners\Pages\ManageLoyaltyPartners;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['platform.default_country_code' => '974', 'platform.currency' => 'QAR']);
    $this->kit = OrderKit::build();
    $this->secret = LoyaltyPartner::newSecret();
    $this->partner = LoyaltyPartner::query()->create([
        'company_id' => $this->kit->company->id, 'brand_id' => $this->kit->brand->id,
        'name' => 'Drive-thru', 'key' => LoyaltyPartner::newKey(), 'secret' => $this->secret,
    ]);
    $this->call = function (string $action, array $body, ?string $secret = null, ?int $at = null): TestResponse {
        $json = json_encode($body, JSON_THROW_ON_ERROR);

        return $this->call('POST', "/api/v1/partners/loyalty/{$action}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SUFRA_PARTNER' => $this->partner->key,
            'HTTP_X_SUFRA_SIGNATURE' => PartnerSignature::header($secret ?? $this->secret, $json, $at ?? time()),
        ], $json);
    };
    $this->member = function (string $phone, int $points): Customer {
        $customer = Customer::for(app(CustomerSignUp::class)->forPhone($phone, 'Mariam'));
        $customer->forceFill(['points' => $points])->save();

        return $customer;
    };
});

it('refuses calls that are not signed by an active partner', function () {
    ($this->call)('balance', ['phone' => '55123456'], secret: 'lts_wrong')->assertUnauthorized();
    ($this->call)('balance', ['phone' => '55123456'], at: time() - 900)->assertUnauthorized();

    $this->partner->update(['is_active' => false]);
    ($this->call)('balance', ['phone' => '55123456'])->assertUnauthorized();
    $this->postJson('/api/v1/partners/loyalty/balance', ['phone' => '55123456'])->assertUnauthorized();
});

it('earns points for a drive-thru order once, making an account for a new phone', function () {
    // QAR 85.50 at 1 point per riyal.
    ($this->call)('earn', ['phone' => '5512 3456', 'ref' => 'dt-1001', 'subtotal' => 8550, 'name' => 'Mariam'])
        ->assertCreated()
        ->assertJson(['data' => ['points' => 85, 'balance' => 85]]);
    ($this->call)('earn', ['phone' => '+97455123456', 'ref' => 'dt-1001', 'subtotal' => 8550])
        ->assertOk()
        ->assertJson(['data' => ['points' => 85, 'balance' => 85]]);

    $user = User::query()->where('phone', '+97455123456')->sole();
    $customer = Customer::for($user);
    expect($user->name)->toBe('Mariam')
        ->and($customer->points)->toBe(85)
        ->and(LoyaltyEntry::query()->where('customer_id', $customer->id)->sole())
        ->type->toBe(LedgerType::PartnerEarn)
        ->external_ref->toBe('dt-1001')
        ->partner_id->toBe($this->partner->id);
});

it('tells the partner the balance and what an order may use', function () {
    ($this->member)('+97455123456', 1000);

    // 50% of QAR 40 is QAR 20, or 400 points at 5 dirhams a point.
    ($this->call)('balance', ['phone' => '55123456', 'subtotal' => 4000])
        ->assertOk()
        ->assertJson(['data' => [
            'member' => true, 'balance' => 1000, 'point_value' => 5,
            'min_redeem_points' => 100, 'max_redeem_points' => 400, 'currency' => 'QAR',
        ]]);
    ($this->call)('balance', ['phone' => '66000000'])
        ->assertOk()
        ->assertJson(['data' => ['member' => false, 'balance' => 0, 'max_redeem_points' => 0]]);
    expect(User::query()->where('phone', '+97466000000')->exists())->toBeFalse();
});

it('spends points at the drive-thru once, within the limits', function () {
    $customer = ($this->member)('+97455123456', 1000);

    ($this->call)('redeem', ['phone' => '55123456', 'ref' => 'dt-2', 'points' => 500, 'subtotal' => 4000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['points' => 'At most 400 points']);
    ($this->call)('redeem', ['phone' => '66000000', 'ref' => 'dt-2', 'points' => 100, 'subtotal' => 4000])
        ->assertUnprocessable()->assertJsonValidationErrors('phone');

    ($this->call)('redeem', ['phone' => '55123456', 'ref' => 'dt-2', 'points' => 300, 'subtotal' => 4000])
        ->assertCreated()
        ->assertJson(['data' => ['points' => 300, 'discount' => 1500, 'balance' => 700]]);
    ($this->call)('redeem', ['phone' => '55123456', 'ref' => 'dt-2', 'points' => 300, 'subtotal' => 4000])
        ->assertOk()
        ->assertJson(['data' => ['points' => 300, 'discount' => 1500, 'balance' => 700]]);

    expect($customer->refresh()->points)->toBe(700);
});

it('gives back what a cancelled drive-thru order used and takes back what it earned', function () {
    $customer = ($this->member)('+97455123456', 1000);
    ($this->call)('redeem', ['phone' => '55123456', 'ref' => 'dt-3', 'points' => 200, 'subtotal' => 4000])->assertCreated();
    ($this->call)('earn', ['phone' => '55123456', 'ref' => 'dt-3', 'subtotal' => 3000])->assertCreated();
    expect($customer->refresh()->points)->toBe(830);

    ($this->call)('reverse', ['ref' => 'dt-3', 'reason' => 'Cancelled'])
        ->assertOk()
        ->assertJson(['data' => ['points' => 170, 'balance' => 1000]]);
    ($this->call)('reverse', ['ref' => 'dt-3'])->assertOk()->assertJson(['data' => ['points' => 0, 'balance' => 1000]]);
    ($this->call)('reverse', ['ref' => 'never-seen'])->assertOk()->assertJson(['data' => ['points' => 0, 'balance' => null]]);

    expect($customer->refresh()->points)->toBe(1000);
});

it('shows drive-thru points by the partner name in the wallet', function () {
    ($this->member)('+97455123456', 0);
    ($this->call)('earn', ['phone' => '55123456', 'ref' => 'dt-4', 'subtotal' => 5000])->assertCreated();

    Sanctum::actingAs(User::query()->where('phone', '+97455123456')->sole(), ['app:customer']);
    $this->getJson('/api/v1/me/loyalty')
        ->assertOk()
        ->assertJsonPath('data.balance', 50)
        ->assertJsonPath('data.ledger.0.type', 'partner_earn')
        ->assertJsonPath('data.ledger.0.label', 'Points earned at Drive-thru');
});

it('lets HQ connect a partner and gives the secret once', function () {
    Filament\Facades\Filament::setCurrentPanel('admin');
    $hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->actingAs($hq);

    Livewire\Livewire::test(ManageLoyaltyPartners::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$this->partner])
        ->callAction('create', ['name' => 'Drive-thru Lusail', 'brand_id' => $this->kit->brand->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Copy this secret now: it is not shown again');

    $added = LoyaltyPartner::query()->where('name', 'Drive-thru Lusail')->sole();
    expect($added->company_id)->toBe($this->kit->company->id)
        ->and($added->key)->toStartWith('ltp_')
        ->and($added->secret)->toStartWith('lts_');
});

it('keeps partners away from staff who are not HQ', function () {
    Filament\Facades\Filament::setCurrentPanel('admin');
    $manager = User::factory()->staff(Role::BranchManager, $this->kit->company->id)->create()->refresh();
    $this->actingAs($manager);

    expect(LoyaltyPartnerResource::canViewAny())->toBeFalse();
});
