<?php

namespace App\Domain\Customers;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\StorefrontProducts;
use App\Domain\Customers\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * STORE-06: the heart on product cards. Logged-in customers keep their favourites on the account;
 * guests keep them in the session, and they are merged into the account at login.
 * Products are identified by their ULID.
 */
final class Favourites
{
    private const KEY = 'favourites';

    /** Most favourites a guest can keep, so the session stays small. */
    private const MAX = 100;

    /** @return list<string> product ULIDs, newest first */
    public function ids(): array
    {
        $customer = auth('web')->user();

        if ($customer instanceof Customer) {
            return DB::table('favourites')
                ->join('products', 'products.id', '=', 'favourites.product_id')
                ->where('favourites.customer_id', $customer->id)
                ->orderByDesc('favourites.id')
                ->pluck('products.ulid')
                ->all();
        }

        return array_values(array_filter((array) session(self::KEY, []), 'is_string'));
    }

    public function has(string $ulid): bool
    {
        return in_array($ulid, $this->ids(), true);
    }

    /** Adds or removes the product. Returns true when it is a favourite now. */
    public function toggle(Product $product): bool
    {
        $customer = auth('web')->user();

        if ($customer instanceof Customer) {
            $existing = DB::table('favourites')->where('customer_id', $customer->id)->where('product_id', $product->id);

            if ($existing->exists()) {
                $existing->delete();

                return false;
            }

            DB::table('favourites')->insert(['customer_id' => $customer->id, 'product_id' => $product->id, 'created_at' => now(), 'updated_at' => now()]);

            return true;
        }

        $ids = $this->ids();

        if (in_array($product->ulid, $ids, true)) {
            session([self::KEY => array_values(array_diff($ids, [$product->ulid]))]);

            return false;
        }

        session([self::KEY => array_slice([$product->ulid, ...$ids], 0, self::MAX)]);

        return true;
    }

    /** After login or sign-up: the guest's hearts go to the account. */
    public function mergeSession(Customer $customer): void
    {
        $ulids = array_values(array_filter((array) session(self::KEY, []), 'is_string'));
        session()->forget(self::KEY);

        if ($ulids === []) {
            return;
        }

        $productIds = Product::query()->whereIn('ulid', $ulids)->pluck('id', 'ulid');

        // Oldest first, so the guest's newest heart ends up newest on the account too.
        foreach (array_reverse($ulids) as $ulid) {
            if ($productId = $productIds->get($ulid)) {
                DB::table('favourites')->insertOrIgnore(['customer_id' => $customer->id, 'product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** Published products of the list, in the order they were added. @return Collection<int, Product> */
    public function products(): Collection
    {
        $ids = $this->ids();

        if ($ids === []) {
            return collect();
        }

        return StorefrontProducts::query()->whereIn('products.ulid', $ids)->get()
            ->sortBy(fn (Product $p) => array_search($p->ulid, $ids, true))
            ->values();
    }
}
