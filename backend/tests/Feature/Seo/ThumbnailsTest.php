<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Seo\Thumbnails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.url' => 'https://order.example.test']);
    Storage::fake('public');

    $this->photo = function (string $path, int $w, int $h): void {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 138, 21, 56));
        ob_start();
        imagejpeg($img, null, 90);
        Storage::disk('public')->put($path, (string) ob_get_clean());
    };
    $this->thumbs = app(Thumbnails::class);
});

it('makes a small WebP copy once and points at it', function () {
    ($this->photo)('products/classic.jpg', 900, 600);

    $url = $this->thumbs->forPath('products/classic.jpg', 240);

    expect($url)->toBe('https://order.example.test/storage/_thumbs/240/products/classic.jpg.webp');
    $size = getimagesizefromstring((string) Storage::disk('public')->get('_thumbs/240/products/classic.jpg.webp'));
    expect($size)->toMatchArray([0 => 240, 1 => 160, 'mime' => 'image/webp']);

    // A second ask reuses the copy.
    $made = Storage::disk('public')->lastModified('_thumbs/240/products/classic.jpg.webp');
    $this->thumbs->forPath('products/classic.jpg', 240);
    expect(Storage::disk('public')->lastModified('_thumbs/240/products/classic.jpg.webp'))->toBe($made);
});

it('takes the photo from its public URL and never enlarges it', function () {
    ($this->photo)('demo/small.jpg', 120, 120);

    expect($this->thumbs->forUrl('https://order.example.test/storage/demo/small.jpg', 240))
        ->toBe('https://order.example.test/storage/_thumbs/240/demo/small.jpg.webp');
    expect(getimagesizefromstring((string) Storage::disk('public')->get('_thumbs/240/demo/small.jpg.webp'))[0])->toBe(120);
});

it('declines what it should not shrink, so the caller keeps the original', function () {
    ($this->photo)('products/classic.jpg', 900, 600);
    Storage::disk('public')->put('docs/menu.pdf', '%PDF');
    Storage::disk('public')->put('products/broken.jpg', 'not an image');

    expect($this->thumbs->forPath('products/classic.jpg', 333))->toBeNull()
        ->and($this->thumbs->forPath('../.env.jpg', 240))->toBeNull()
        ->and($this->thumbs->forPath('products/missing.jpg', 240))->toBeNull()
        ->and($this->thumbs->forPath('docs/menu.pdf', 240))->toBeNull()
        ->and($this->thumbs->forPath('products/broken.jpg', 240))->toBeNull()
        ->and($this->thumbs->forPath('_thumbs/240/products/classic.jpg.webp', 240))->toBeNull()
        ->and($this->thumbs->forUrl('https://cdn.example.test/photo.jpg', 240))->toBeNull()
        ->and($this->thumbs->forUrl(null, 240))->toBeNull();
});

it('gives the API a sized copy, or the original link exactly as before', function () {
    ($this->photo)('covers/house.jpg', 1600, 900);
    Storage::disk('public')->put('covers/broken.jpg', 'not an image');

    expect($this->thumbs->asset('covers/house.jpg', Thumbnails::COVER))
        ->toBe(asset('storage/_thumbs/1280/covers/house.jpg.webp'))
        ->and($this->thumbs->asset('covers/broken.jpg', Thumbnails::COVER))->toBe(asset('storage/covers/broken.jpg'))
        ->and($this->thumbs->asset('covers/missing.jpg', Thumbnails::COVER))->toBe(asset('storage/covers/missing.jpg'))
        ->and($this->thumbs->asset(null, Thumbnails::COVER))->toBeNull()
        ->and($this->thumbs->asset('', Thumbnails::DISH))->toBeNull();
    expect(getimagesizefromstring((string) Storage::disk('public')->get('_thumbs/1280/covers/house.jpg.webp')))
        ->toMatchArray([0 => 1280, 1 => 720]);
});

it('serves brand covers to the apps as the sized copy', function () {
    ($this->photo)('covers/house.jpg', 1600, 900);
    Brand::factory()->create(['slug' => 'house', 'is_active' => true, 'cover_path' => 'covers/house.jpg']);

    $this->getJson('/api/v1/brands')->assertOk()
        ->assertJsonPath('data.0.cover_url', asset('storage/_thumbs/1280/covers/house.jpg.webp'));
});

it('finds the original behind a copy, for search engines and further copies', function () {
    ($this->photo)('products/classic.jpg', 900, 900);
    $copy = 'https://order.example.test/storage/_thumbs/720/products/classic.jpg.webp';

    expect($this->thumbs->originalUrl($copy))->toBe('https://order.example.test/storage/products/classic.jpg')
        ->and($this->thumbs->originalUrl('https://cdn.example.test/a.jpg'))->toBe('https://cdn.example.test/a.jpg')
        ->and($this->thumbs->originalUrl(null))->toBeNull()
        ->and($this->thumbs->forUrl($copy, 240))->toBe('https://order.example.test/storage/_thumbs/240/products/classic.jpg.webp');
});
