<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\MenuBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function __invoke(Request $request, Branch $branch, MenuBuilder $menus): JsonResponse
    {
        abort_unless($branch->is_active, 404);

        $menu = $menus->forBranch($branch, app()->getLocale());
        $etag = '"'.md5((string) json_encode($menu)).'"';

        // Apps re-open the menu often: answer 304 when nothing changed.
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)->setEtag(trim($etag, '"'));
        }

        return response()->json(['data' => $menu])
            ->setEtag(trim($etag, '"'))
            ->header('Cache-Control', 'private, max-age=0, must-revalidate');
    }
}
