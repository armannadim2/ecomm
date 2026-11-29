{{-- Double opt-in confirmation (MKT-04). Variables: $store, $confirmUrl. --}}
@extends('emails.layout')

@section('title', __('Confirma tu suscripción a :store', ['store' => $store->store_name]))
@section('preheader', __('Un clic y recibirás nuestras novedades y ofertas.'))
@section('footer_note', __('Si no has pedido esta suscripción, ignora este mensaje: no te escribiremos más.'))

@section('content')
    <img src="{{ asset('brand/totimes-horizontal-color.png') }}" width="183" height="44" alt="{{ $store->store_name }}"
         style="display:block;width:183px;height:auto;border:0;margin-bottom:24px;">

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;background:#fdf1ec;border-radius:12px;">
        <tr>
            <td class="tm-pad" style="padding:24px;">
                <h1 style="margin:0 0 8px;font-size:26px;line-height:32px;font-weight:800;color:#1d3557;">{{ __('Confirma tu suscripción') }}</h1>
                <p style="margin:0 0 20px;font-size:16px;line-height:24px;color:#4a5b76;">{{ __('Quieres recibir el boletín de :store con novedades y ofertas. Confirma tu correo para empezar; si no lo confirmas, no te enviaremos nada.', ['store' => $store->store_name]) }}</p>
                <a href="{{ $confirmUrl }}" style="display:inline-block;padding:14px 28px;border-radius:10px;background:#c4431c;color:#ffffff;font-size:16px;font-weight:800;text-decoration:none;">{{ __('Confirmar suscripción') }}</a>
                <p style="margin:16px 0 0;font-size:12px;line-height:18px;color:#4a5b76;">{{ __('El enlace sirve durante 7 días.') }}</p>
            </td>
        </tr>
    </table>
@endsection
