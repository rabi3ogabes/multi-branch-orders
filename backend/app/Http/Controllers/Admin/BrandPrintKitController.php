<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branding\PrintKit;
use App\Filament\Resources\Brands\BrandResource;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The brand's print kit: a counter sign and packaging stickers carrying its
 * storefront link as a QR code. A plain page (no admin chrome) so the browser
 * prints the sheets at their true size.
 */
class BrandPrintKitController extends Controller
{
    public function __invoke(Brand $brand, PrintKit $kit): View
    {
        Gate::authorize('view', $brand);

        return view('admin.print-kit', $kit->for($brand) + [
            'back' => BrandResource::getUrl('index'),
        ]);
    }
}
