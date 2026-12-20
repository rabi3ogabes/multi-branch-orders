<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Branding\PrintKit;
use App\Domain\Identity\Enums\Role;
use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Models\User;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    config(['whatsapp.display_number' => null]);
    $this->brand = $this->kit->brand;
    $this->url = route('filament.admin.brands.print-kit', ['brand' => $this->brand]);
    $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
});

/** Draws a code as a picture and reads it back, the way a phone camera would. */
function scanPrintKitCode(string $data, bool $logoSpace = true): string
{
    $kit = app(PrintKit::class);
    $png = (new QRCode($kit->options(QRGdImagePNG::class, $logoSpace)))->render($data);

    return (string) (new QRCode($kit->options(QRGdImagePNG::class, $logoSpace)))->readFromBlob($png);
}

it('gives HQ a print-ready sign and sticker sheet for the brand link', function () {
    $this->actingAs($this->hq);

    $html = $this->get($this->url)->assertOk()->assertHeader('content-type', 'text/html; charset=UTF-8')->getContent();

    expect($html)
        ->toContain('<meta name="robots" content="noindex, nofollow">')
        ->toContain('<symbol id="qr-store" viewBox=')
        ->toContain(e($this->brand->name_ar))
        ->toContain(e($this->brand->name_en))
        ->toContain('/b/'.$this->brand->slug)
        ->toContain('@page sign { size: A5 portrait')
        ->toContain('@page stickers { size: A4 portrait')
        ->toContain('اطلب أونلاين')
        ->toContain('Order online')
        ->toContain('اطلب مرة ثانية')
        ->not->toContain('qr-whatsapp')
        // One code on the sign, twelve on the sticker sheet, all drawing the same symbol.
        ->and(substr_count($html, 'href="#qr-store"'))->toBe(13);
});

it('prints a code that scans back to the brand link', function () {
    $link = url('/b/'.$this->brand->slug);

    expect(scanPrintKitCode($link))->toBe($link)
        ->and(app(PrintKit::class)->for($this->brand)['link'])->toBe($link);
});

it('adds the WhatsApp ordering code once the number is set', function () {
    config(['whatsapp.display_number' => '+974 5000 0000']);
    $this->actingAs($this->hq);

    $kit = app(PrintKit::class)->for($this->brand);
    $html = $this->get($this->url)->assertOk()->getContent();

    expect($kit['whatsapp'])->toStartWith('https://wa.me/97450000000?text=')
        ->toContain(rawurlencode('#b:'.$this->brand->slug))
        ->and(scanPrintKitCode((string) $kit['whatsapp'], logoSpace: false))->toBe($kit['whatsapp'])
        ->and($html)->toContain('<symbol id="qr-whatsapp"')
        ->and($html)->toContain('أو اطلب عبر واتساب');
});

it('opens only for staff who can see the brand', function () {
    $this->get($this->url)->assertRedirect('/admin/login');

    $manager = User::factory()->staff(Role::BrandManager, $this->kit->company->id)->create()->refresh();
    $manager->managedBrands()->attach($this->brand);
    $other = Brand::factory()->for($this->kit->company)->create();
    $foreign = Brand::factory()->for(Company::factory())->create();

    $this->actingAs($manager)->get($this->url)->assertOk();
    $this->actingAs($manager)->get(route('filament.admin.brands.print-kit', ['brand' => $other]))->assertNotFound();
    $this->actingAs($this->hq)->get(route('filament.admin.brands.print-kit', ['brand' => $foreign]))->assertNotFound();
});

it('puts the print kit on the brand list and the brand page', function () {
    $this->actingAs($this->hq);
    $link = route('filament.admin.brands.print-kit', ['brand' => $this->brand]);

    Livewire::test(ListBrands::class)->assertSeeHtml($link);
    Livewire::test(EditBrand::class, ['record' => $this->brand->getRouteKey()])->assertSeeHtml($link);
});

it('prints accents in the brand colour only when it reads on white paper', function (mixed $colour, string $ink) {
    expect(PrintKit::printableColour($colour))->toBe($ink);
})->with([
    'deep green kept' => ['#1b5e20', '#1B5E20'],
    'no hash kept' => ['8A1538', '#8A1538'],
    'pale yellow falls back' => ['#FFE066', '#8A1538'],
    'white falls back' => ['#ffffff', '#8A1538'],
    'not a colour' => ['tomato', '#8A1538'],
    'missing' => [null, '#8A1538'],
]);
