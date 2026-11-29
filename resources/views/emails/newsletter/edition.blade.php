{{--
    Newsletter edition (Stitch «Newsletter Edició Actual»), simplified to what the shop can really offer:
    headline + intro, a featured story, up to 3 products and a free text. Variables: $newsletter, $products, $store, $unsubscribeUrl, $test.
--}}
@extends('emails.layout')
@php use App\Support\Money; @endphp

@section('title', $newsletter->subject)
@section('preheader', $newsletter->intro ?: $newsletter->headline)
@section('footer_note')
    {{ __('Recibes este boletín porque te suscribiste en :store.', ['store' => $store->store_name]) }}
    @if ($test)
        <strong>{{ __('(Esto es una prueba: el enlace de baja no funciona.)') }}</strong>
    @else
        <a href="{{ $unsubscribeUrl }}" style="color:#1d3557;">{{ __('Darme de baja') }}</a>
    @endif
@endsection

@section('content')
    <img src="{{ asset('brand/totimes-horizontal-color.png') }}" width="183" height="44" alt="{{ $store->store_name }}"
         style="display:block;width:183px;height:auto;border:0;margin-bottom:24px;">

    <h1 style="margin:0 0 8px;font-size:30px;line-height:36px;font-weight:800;color:#1d3557;">{{ $newsletter->headline }}</h1>
    @if ($newsletter->intro)
        <p style="margin:0 0 24px;font-size:16px;line-height:24px;color:#4a5b76;">{{ $newsletter->intro }}</p>
    @endif

    @if ($newsletter->feature_title)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;background:#fdf1ec;border-radius:12px;">
            <tr>
                <td class="tm-pad" style="padding:24px;">
                    <div style="font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#c4431c;">{{ __('Portada de la semana') }}</div>
                    <h2 style="margin:6px 0 8px;font-size:22px;line-height:28px;font-weight:800;color:#1d3557;">{{ $newsletter->feature_title }}</h2>
                    @if ($newsletter->feature_body)
                        <p style="margin:0 0 16px;font-size:15px;line-height:23px;color:#4a5b76;">{!! nl2br(e($newsletter->feature_body)) !!}</p>
                    @endif
                    @if ($newsletter->feature_cta_url)
                        <a href="{{ $newsletter->feature_cta_url }}" style="display:inline-block;padding:12px 22px;border-radius:10px;background:#c4431c;color:#ffffff;font-size:14px;font-weight:800;text-decoration:none;">{{ $newsletter->feature_cta_label ?: __('Ver más') }}</a>
                    @endif
                </td>
            </tr>
        </table>
    @endif

    @if ($products->isNotEmpty())
        <h2 style="margin:0 0 12px;font-size:20px;line-height:26px;font-weight:800;color:#1d3557;">{{ __('Ofertas y novedades') }}</h2>
        @foreach ($products as $product)
            @php
                $variant = $product->variants->sortBy('price_cents')->first();
                $image = $product->imageUrl('thumb');
                $compare = $variant?->compare_at_price_cents && $variant->compare_at_price_cents > $variant->price_cents ? $variant->compare_at_price_cents : null;
            @endphp
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:8px;background:#fdf1ec;border-radius:12px;">
                <tr>
                    <td width="96" style="padding:12px 0 12px 12px;vertical-align:middle;">
                        @if ($image)
                            <img src="{{ $image }}" width="80" height="80" alt="" style="display:block;width:80px;height:80px;border-radius:8px;object-fit:cover;background:#ffffff;">
                        @else
                            <div style="width:80px;height:80px;border-radius:8px;background:#ffffff;text-align:center;line-height:80px;font-size:28px;">&#128230;</div>
                        @endif
                    </td>
                    <td style="padding:12px;vertical-align:middle;">
                        <a href="{{ route('store.product', $product->slug) }}" style="font-size:16px;line-height:22px;font-weight:700;color:#1d3557;text-decoration:none;">{{ $product->name }}</a>
                        @if ($variant)
                            <div style="margin-top:4px;font-size:18px;font-weight:800;color:#c4431c;">
                                {{ Money::format($variant->price_cents) }}
                                @if ($compare)<span style="font-size:12px;font-weight:400;color:#596579;text-decoration:line-through;">{{ Money::format($compare) }}</span>@endif
                            </div>
                        @endif
                    </td>
                    <td align="right" style="padding:12px;vertical-align:middle;">
                        <a href="{{ route('store.product', $product->slug) }}" style="display:inline-block;padding:9px 14px;border-radius:8px;background:#1d3557;color:#ffffff;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap;">{{ __('Ver producto') }}</a>
                    </td>
                </tr>
            </table>
        @endforeach
    @endif

    @if ($newsletter->extra_body)
        <div style="margin:24px 0 0;font-size:15px;line-height:23px;color:#4a5b76;">{!! nl2br(e($newsletter->extra_body)) !!}</div>
    @endif

    <div style="margin:28px 0 0;text-align:center;">
        <a href="{{ route('store.home') }}" style="display:inline-block;padding:14px 28px;border-radius:10px;background:#c4431c;color:#ffffff;font-size:15px;font-weight:800;text-decoration:none;">{{ __('Visitar la tienda') }}</a>
    </div>
@endsection
