{{-- Verify the e-mail address of a new customer (MAIL-02). Variables: $url (signed), $customer, $store. --}}
@extends('emails.layout')

@section('title', __('Verifica tu correo en :store', ['store' => $store->store_name]))
@section('preheader', __('Un clic para activar tu cuenta.'))
@section('footer_note', __('Si no has creado una cuenta en :store, ignora este mensaje.', ['store' => $store->store_name]))

@section('content')
    <img src="{{ asset('brand/totimes-horizontal-color.png') }}" width="183" height="44" alt="{{ $store->store_name }}"
         style="display:block;width:183px;height:auto;border:0;margin-bottom:24px;">

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;background:#fdf1ec;border-radius:12px;">
        <tr>
            <td class="tm-pad" style="padding:24px;">
                <h1 style="margin:0 0 8px;font-size:26px;line-height:32px;font-weight:800;color:#1d3557;">{{ __('¡Hola, :name! Verifica tu correo', ['name' => $customer->first_name]) }}</h1>
                <p style="margin:0 0 20px;font-size:16px;line-height:24px;color:#4a5b76;">{{ __('Gracias por crear tu cuenta. Confirma que este correo es tuyo para poder hacer pedidos y consultar tus compras.') }}</p>
                <a href="{{ $url }}" style="display:inline-block;padding:14px 28px;border-radius:10px;background:#c4431c;color:#ffffff;font-size:16px;font-weight:800;text-decoration:none;">{{ __('Verificar mi correo') }}</a>
                <p style="margin:16px 0 0;font-size:12px;line-height:18px;color:#4a5b76;">{{ __('Si el botón no funciona, copia esta dirección en tu navegador:') }}<br><span style="word-break:break-all;color:#1d3557;">{{ $url }}</span></p>
            </td>
        </tr>
    </table>
@endsection
