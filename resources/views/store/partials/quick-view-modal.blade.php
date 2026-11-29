{{-- Quick view modal (STORE-05), filled by resources/js/quickview.js. One per page, at the end of the layout. --}}
<div x-data x-cloak x-show="$store.quick.open" x-on:keydown.escape.window="$store.quick.open && $store.quick.close()"
     class="fixed inset-0 z-[60] flex items-end justify-center bg-primary/50 p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-label="{{ __('Vista rápida') }}"
     x-on:click.self="$store.quick.close()">
    <div class="relative max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
        <button type="button" x-on:click="$store.quick.close()" class="absolute right-3 top-3 z-10 rounded-full bg-white/90 p-1.5 text-primary shadow hover:text-secondary" aria-label="{{ __('Cerrar') }}">
            @svg('heroicon-o-x-mark', 'size-5')
        </button>
        <p x-show="$store.quick.loading" class="p-10 text-center text-sm text-outline">{{ __('Cargando…') }}</p>
        <p x-show="$store.quick.error" class="p-10 text-center text-sm font-semibold text-error" role="alert">{{ __('No hemos podido cargar el producto. Inténtalo de nuevo.') }}</p>
        <div x-html="$store.quick.html"></div>
    </div>
</div>
