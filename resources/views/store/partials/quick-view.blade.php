{{-- Quick view content (STORE-05), returned as an HTML fragment. Expects: $product (storefront query: media, variants, brand, categories). --}}
@php
    use App\Support\Money;

    $variants = $product->variants->sortBy('position')->values();
    $first = $variants->first(fn ($v) => ! $v->track_stock || $v->stock > 0) ?? $variants->first();
    $image = $product->imageUrl('medium');
    $many = $variants->count() > 1;
    $data = $variants->map(fn ($v) => [
        'id' => $v->ulid,
        'price' => Money::format($v->price_cents),
        'compare' => $v->compare_at_price_cents && $v->compare_at_price_cents > $v->price_cents ? Money::format($v->compare_at_price_cents) : null,
        'available' => ! $v->track_stock || $v->stock > 0,
    ])->all();
@endphp
<div class="grid grid-cols-1 gap-6 p-5 sm:grid-cols-2 sm:p-6" x-data="{ variants: @js($data), selected: @js($first?->ulid), get current() { return this.variants.find(v => v.id === this.selected) } }">
    <div class="aspect-square overflow-hidden rounded-xl bg-surface-container">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $product->name }}" class="size-full object-cover">
        @else
            <div class="flex size-full items-center justify-center text-outline" aria-hidden="true">@svg('heroicon-o-photo', 'size-12')</div>
        @endif
    </div>
    <div class="flex flex-col gap-3">
        @if ($product->brand)
            <p class="text-xs font-bold uppercase tracking-wider text-secondary">{{ $product->brand->name }}</p>
        @endif
        <h2 class="text-xl font-black leading-snug text-primary">{{ $product->name }}</h2>
        <p class="flex items-baseline gap-2">
            <strong class="text-2xl font-black text-primary" x-text="current?.price">{{ Money::format($first?->price_cents ?? 0) }}</strong>
            <del class="text-sm text-outline" x-show="current?.compare" x-text="current?.compare" x-cloak></del>
            <span class="text-xs text-outline">{{ __('IVA incluido') }}</span>
        </p>
        @if ($product->short_description)
            <p class="text-sm text-on-surface-variant">{{ $product->short_description }}</p>
        @endif

        <form method="post" action="{{ route('cart.add') }}" class="mt-1 flex flex-col gap-3" x-data="addToCart" x-on:submit.prevent="await submit(); $store.quick.close()">
            @csrf
            @if ($many)
                <label class="flex flex-col gap-1 text-sm font-bold text-primary">
                    {{ __('Opción') }}
                    <select name="variant" x-model="selected" class="rounded-xl border border-outline-variant bg-surface-container-low px-3 py-2.5 text-sm font-medium">
                        @foreach ($variants as $v)
                            <option value="{{ $v->ulid }}" @disabled($v->track_stock && $v->stock < 1)>{{ $v->name ?: $v->sku }}@if ($v->track_stock && $v->stock < 1) — {{ __('Agotado') }}@endif</option>
                        @endforeach
                    </select>
                </label>
            @else
                <input type="hidden" name="variant" value="{{ $first?->ulid }}">
            @endif
            <button type="submit" :disabled="! current?.available"
                    class="flex items-center justify-center gap-2 rounded-xl bg-secondary px-5 py-3 text-sm font-extrabold text-white shadow-cta transition-colors hover:bg-secondary-hover disabled:cursor-not-allowed disabled:opacity-50">
                @svg('heroicon-o-shopping-cart', 'size-5')
                <span x-text="current?.available ? @js(__('Añadir a la cesta')) : @js(__('Agotado'))">{{ __('Añadir a la cesta') }}</span>
            </button>
        </form>

        <a href="{{ route('store.product', $product->slug) }}" class="text-sm font-bold text-secondary hover:underline">{{ __('Ver la ficha completa') }} →</a>
    </div>
</div>
