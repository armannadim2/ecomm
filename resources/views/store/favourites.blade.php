@extends('store.layouts.app')

{{-- Variables: $products (Collection<Product>, storefront query, in the order they were saved). --}}

@section('title', __('Mis favoritos'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <nav aria-label="{{ __('Ruta') }}" class="mb-4 flex flex-wrap items-center gap-1.5 text-xs text-on-surface-variant">
        <a href="{{ route('store.home') }}" class="hover:text-secondary">{{ __('Inicio') }}</a>
        @svg('heroicon-o-chevron-right', 'size-3 text-outline')
        <span aria-current="page" class="font-bold text-primary">{{ __('Mis favoritos') }}</span>
    </nav>

    <section class="rounded-2xl bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-wrap items-baseline gap-x-2">
            <h1 class="text-2xl font-extrabold tracking-tight text-primary sm:text-3xl">{{ __('Mis favoritos') }}</h1>
            <span class="text-base font-medium text-on-surface-variant">{{ trans_choice(':count producto|:count productos', $products->count()) }}</span>
        </div>
        @guest('web')
            <p class="mt-2 max-w-2xl text-sm text-on-surface-variant">
                {{ __('Se guardan en este navegador. Si inicias sesión, los conservas en tu cuenta y los ves desde cualquier dispositivo.') }}
                <a href="{{ route('login') }}" class="font-bold text-secondary hover:underline">{{ __('Entrar') }}</a>
            </p>
        @endguest
    </section>

    @if ($products->isEmpty())
        <section class="mt-5 flex flex-col items-center gap-3 rounded-2xl bg-white p-10 text-center shadow-sm">
            <span class="flex size-14 items-center justify-center rounded-full bg-secondary-container text-secondary" aria-hidden="true">@svg('heroicon-o-heart', 'size-7')</span>
            <h2 class="text-xl font-extrabold text-primary">{{ __('Todavía no tienes favoritos') }}</h2>
            <p class="max-w-md text-sm text-on-surface-variant">{{ __('Toca el corazón de un producto para guardarlo aquí y encontrarlo más tarde.') }}</p>
            <a href="{{ route('store.categories') }}" class="mt-1 inline-flex items-center gap-2 rounded-xl bg-secondary px-6 py-3 text-sm font-bold text-white shadow-cta transition-colors hover:bg-secondary-hover">
                @svg('heroicon-o-squares-2x2', 'size-5') {{ __('Ver categorías') }}
            </a>
        </section>
    @else
        <div class="mt-5 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
            @foreach ($products as $product)
                @include('store.partials.product-card', ['product' => $product])
            @endforeach
        </div>
    @endif
@endsection
