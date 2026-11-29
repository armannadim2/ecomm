<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Catalog\Queries\StorefrontProducts;
use App\Domain\Marketing\Policies\NewsletterPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** One edition of the newsletter (MKT-04): written in the admin, sent to the confirmed subscribers. */
#[Fillable([
    'subject', 'headline', 'intro', 'feature_title', 'feature_body', 'feature_cta_label', 'feature_cta_url',
    'product_ulids', 'extra_body',
])]
#[UsePolicy(NewsletterPolicy::class)]
class Newsletter extends Model
{
    use HasUlids;

    public const MAX_PRODUCTS = 3;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected function casts(): array
    {
        return [
            'product_ulids' => 'array',
            'sent_at' => 'datetime',
            'recipients_count' => 'integer',
        ];
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    /** The chosen products that can still be bought, in the chosen order. @return Collection<int, \App\Domain\Catalog\Models\Product> */
    public function products(): Collection
    {
        $ulids = array_slice(array_values((array) $this->product_ulids), 0, self::MAX_PRODUCTS);

        if ($ulids === []) {
            return collect();
        }

        return StorefrontProducts::query()->whereIn('products.ulid', $ulids)->get()
            ->sortBy(fn ($p) => array_search($p->ulid, $ulids, true))
            ->values();
    }
}
