<?php

namespace App\Http\Controllers\Store;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Favourites;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** STORE-06: favourites (the heart on cards and in the header), also for guests. */
class FavouriteController extends Controller
{
    public function index(Favourites $favourites): View
    {
        return view('store.favourites', ['products' => $favourites->products()]);
    }

    /** ULIDs of the favourites. Read by the browser, so it also works on cached pages. */
    public function ids(Favourites $favourites): JsonResponse
    {
        $ids = $favourites->ids();

        return response()->json(['ids' => $ids, 'count' => count($ids)])->header('Cache-Control', 'no-store, private');
    }

    public function toggle(Request $request, Favourites $favourites, string $ulid): JsonResponse|RedirectResponse
    {
        $product = Product::query()->published()->where('ulid', $ulid)->firstOrFail();
        $isFavourite = $favourites->toggle($product);
        $count = count($favourites->ids());

        if ($request->expectsJson()) {
            return response()->json(['favourite' => $isFavourite, 'count' => $count]);
        }

        return back()->with('status', $isFavourite
            ? __('«:product» se ha guardado en tus favoritos.', ['product' => $product->name])
            : __('«:product» ya no está en tus favoritos.', ['product' => $product->name]));
    }
}
