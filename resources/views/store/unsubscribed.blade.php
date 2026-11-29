@extends('store.layouts.app')

@section('title', __('Baja de comunicaciones'))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <section class="mx-auto flex max-w-xl flex-col items-center gap-3 rounded-2xl bg-white p-10 text-center shadow-sm">
        <span class="flex size-14 items-center justify-center rounded-full bg-success-container text-on-success-fixed-variant" aria-hidden="true">@svg('heroicon-o-check', 'size-7')</span>
        <h1 class="text-2xl font-extrabold text-primary">{{ __('Te has dado de baja') }}</h1>
        <p class="text-sm text-on-surface-variant">{{ __('No volveremos a enviarte correos promocionales. Seguirás recibiendo los avisos de tus pedidos.') }}</p>
        <a href="{{ route('store.home') }}" class="mt-2 inline-flex items-center gap-2 rounded-xl bg-secondary px-6 py-3 text-sm font-bold text-white shadow-cta transition-colors hover:bg-secondary-hover">{{ __('Volver a la tienda') }}</a>
    </section>
@endsection
