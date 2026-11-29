{{--
    Abandoned-cart reminder (MAIL-03). Variables: $customer, $lines (list of {variant, quantity}), $store, $cartUrl, $unsubscribeUrl.
    Marketing e-mail: sent only to customers who agreed to receive them.
--}}
@extends('emails.layout')
@php
    use App\Support\Money;
    $total = collect($lines)->sum(fn ($l) => $l['variant']->price_cents * $l['quantity']);
@endphp

@section('title', __('Tu cesta te está esperando en :store', ['store' => $store->store_name]))
@section('preheader', __('Hemos guardado tu cesta: :count artículos por :total.', ['count' => collect($lines)->sum('quantity'), 'total' => Money::format($total)]))
@section('footer_note')
    {{ __('Te enviamos este aviso porque aceptaste recibir comunicaciones de :store.', ['store' => $store->store_name]) }}
    <a href="{{ $unsubscribeUrl }}" style="color:#1d3557;">{{ __('Darme de baja') }}</a>
@endsection

@section('content')
    <img src="{{ asset('brand/totimes-horizontal-color.png') }}" width="183" height="44" alt="{{ $store->store_name }}"
         style="display:block;width:183px;height:auto;border:0;margin-bottom:24px;">

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;background:#fdf1ec;border-radius:12px;">
        <tr>
            <td class="tm-pad" style="padding:24px;">
                <h1 style="margin:0 0 8px;font-size:26px;line-height:32px;font-weight:800;color:#1d3557;">{{ __('¡Hola, :name! Tu cesta te está esperando', ['name' => $customer->first_name]) }} &#128722;</h1>
                <p style="margin:0;font-size:16px;line-height:24px;color:#4a5b76;">{{ __('Dejaste estos productos en tu cesta. Los hemos guardado para ti; si siguen en stock, puedes terminar tu compra en un minuto.') }}</p>
            </td>
        </tr>
    </table>

    @foreach ($lines as $line)
        @php
            $variant = $line['variant'];
            $image = $variant->product->imageUrl('thumb');
        @endphp
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:8px;background:#fdf1ec;border-radius:12px;">
            <tr>
                <td width="80" style="padding:12px 0 12px 12px;vertical-align:middle;">
                    @if ($image)
                        <img src="{{ $image }}" width="64" height="64" alt="" style="display:block;width:64px;height:64px;border-radius:8px;object-fit:cover;background:#ffffff;">
                    @else
                        <div style="width:64px;height:64px;border-radius:8px;background:#ffffff;text-align:center;line-height:64px;font-size:24px;">&#128230;</div>
                    @endif
                </td>
                <td style="padding:12px;vertical-align:middle;">
                    <div style="font-size:15px;line-height:20px;font-weight:700;color:#1d3557;">{{ $variant->product->name }}</div>
                    @if ($variant->name)<div style="font-size:12px;line-height:16px;color:#4a5b76;">{{ $variant->name }}</div>@endif
                </td>
                <td align="right" style="padding:12px;vertical-align:middle;white-space:nowrap;">
                    <div style="font-size:11px;line-height:14px;color:#4a5b76;">{{ __('Cantidad') }}: {{ $line['quantity'] }}</div>
                    <div style="font-size:18px;line-height:24px;font-weight:700;color:#1d3557;">{{ Money::format($variant->price_cents * $line['quantity']) }}</div>
                </td>
            </tr>
        </table>
    @endforeach

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0 24px;">
        <tr>
            <td style="font-size:14px;color:#4a5b76;">{{ __('Total (IVA incluido, sin envío)') }}</td>
            <td align="right" style="font-size:22px;font-weight:800;color:#c4431c;">{{ Money::format($total) }}</td>
        </tr>
    </table>

    @isset($offer)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;background:#1d3557;border-radius:12px;">
            <tr>
                <td class="tm-pad" style="padding:20px 24px;text-align:center;">
                    <div style="font-size:12px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#f5e1d8;">{{ __('Un detalle para ti') }}</div>
                    <div style="margin:6px 0;font-size:15px;line-height:22px;color:#ffffff;">
                        {{ __('Usa este código en tu cesta y ahórrate :value.', ['value' => $offer->type === \App\Domain\Marketing\Enums\DiscountType::FreeShipping ? __('el envío') : $offer->valueLabel()]) }}
                    </div>
                    <div style="display:inline-block;padding:8px 18px;border:2px dashed #e4572e;border-radius:8px;font-size:22px;font-weight:800;letter-spacing:.12em;color:#ffffff;">{{ $offer->code }}</div>
                    @if ($offer->ends_at)
                        <div style="margin-top:8px;font-size:12px;color:#f5e1d8;">{{ __('Válido hasta el :date.', ['date' => $offer->ends_at->timezone('Europe/Madrid')->locale(app()->getLocale())->isoFormat('LL')]) }}</div>
                    @endif
                </td>
            </tr>
        </table>
    @endisset

    <div style="margin-bottom:24px;text-align:center;">
        <a href="{{ $cartUrl }}" style="display:inline-block;padding:14px 28px;border-radius:10px;background:#c4431c;color:#ffffff;font-size:16px;font-weight:800;text-decoration:none;">{{ __('Terminar mi compra') }}</a>
        <p style="margin:12px 0 0;font-size:12px;line-height:18px;color:#4a5b76;">{{ __('Recogida gratis en la tienda en cuanto esté lista tu compra.') }}</p>
    </div>

    @if ($store->email)
        <p style="margin:0;font-size:12px;line-height:18px;color:#4a5b76;">{{ __('¿Dudas? Escríbenos a :email y te ayudamos.', ['email' => $store->email]) }}</p>
    @endif
@endsection
