{{--
    The favourites heart (STORE-06). Expects: $product, optional $class (positioning/size classes).
    A plain form (works without JavaScript); the state comes from the browser store, so cached pages are right too.
--}}
@php $ulid = $product->ulid; @endphp
<form method="post" action="{{ route('favourites.toggle', $ulid) }}" class="{{ $class ?? 'relative z-10' }}"
      x-data x-on:submit.prevent="$store.fav.toggle(@js($ulid), $el)">
    @csrf
    <button type="submit"
            class="flex size-9 items-center justify-center rounded-full bg-white/95 text-primary shadow-sm transition-all hover:scale-110 hover:text-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary active:scale-95"
            :aria-pressed="$store.fav.has(@js($ulid)).toString()"
            :aria-label="$store.fav.has(@js($ulid)) ? @js(__('Quitar «:product» de favoritos', ['product' => $product->name])) : @js(__('Guardar «:product» en favoritos', ['product' => $product->name]))"
            aria-label="{{ __('Guardar «:product» en favoritos', ['product' => $product->name]) }}">
        <span x-show="!$store.fav.has(@js($ulid))">@svg('heroicon-o-heart', 'size-5')</span>
        <span x-cloak x-show="$store.fav.has(@js($ulid))" class="text-secondary">@svg('heroicon-s-heart', 'size-5')</span>
    </button>
</form>
