<?php

use App\Http\Controllers\Admin\OrderMailPreviewController;
use App\Http\Controllers\Admin\PageEditorPreviewController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\Store\AccountController;
use App\Http\Controllers\Store\AuthController;
use App\Http\Controllers\Store\CartController;
use App\Http\Controllers\Store\CatalogController;
use App\Http\Controllers\Store\CheckoutController;
use App\Http\Controllers\Store\CookieConsentController;
use App\Http\Controllers\Store\FavouriteController;
use App\Http\Controllers\Store\LocaleController;
use App\Http\Controllers\Store\MarketingUnsubscribeController;
use App\Http\Controllers\Store\NewsletterController;
use App\Http\Controllers\Store\PageController;
use App\Http\Controllers\Store\PaymentController;
use App\Http\Controllers\Store\ReturnRequestController;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Support\Facades\Route;

/*
| Storefront (Spanish URLs). Route names are English and stable: views and
| the future storefront design refer to names, never to hard-coded paths.
*/

// Catalogue pages are served from the page cache to visitors without a cart or session data (CachePublicPage).
Route::middleware('page.cache')->group(function () {
    Route::get('/', [CatalogController::class, 'home'])->name('store.home');
    Route::get('/categorias', [CatalogController::class, 'categories'])->name('store.categories');
    Route::get('/categoria/{slug}', [CatalogController::class, 'category'])->name('store.category');
    Route::get('/producto/{slug}', [CatalogController::class, 'product'])->name('store.product');
    Route::get('/pagina/{slug}', [PageController::class, 'show'])->name('store.page');
});
Route::get('/producto/{slug}/vista-rapida', [CatalogController::class, 'quickView'])->name('store.product.quick')->middleware('throttle:120,1');
Route::get('/buscar', [CatalogController::class, 'search'])->name('store.search')->middleware('throttle:60,1');
Route::get('/sitemap.xml', [PageController::class, 'sitemap'])->name('store.sitemap');
Route::get('/robots.txt', [PageController::class, 'robots'])->name('store.robots');
Route::get('/idioma/{locale}', LocaleController::class)->name('locale.switch');

// Favourites (STORE-06): guests keep them in the session, customers on their account.
Route::get('/favoritos', [FavouriteController::class, 'index'])->name('store.favourites');
Route::get('/favoritos/ids', [FavouriteController::class, 'ids'])->name('favourites.ids');
Route::post('/favoritos/{ulid}', [FavouriteController::class, 'toggle'])->name('favourites.toggle')->middleware('throttle:60,1');

// Cart and checkout
Route::get('/cesta', [CartController::class, 'show'])->name('cart.show');
Route::get('/cesta/resumen', [CartController::class, 'summary'])->name('cart.summary');
Route::post('/cesta', [CartController::class, 'add'])->name('cart.add')->middleware('throttle:60,1');
Route::post('/cesta/cupon', [CartController::class, 'applyCoupon'])->name('cart.coupon')->middleware('throttle:15,1');
Route::delete('/cesta/cupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::patch('/cesta/{variant}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cesta/{variant}', [CartController::class, 'remove'])->name('cart.remove');
Route::delete('/cesta', [CartController::class, 'clear'])->name('cart.clear');
Route::post('/cesta/confirmar', [CheckoutController::class, 'store'])->name('checkout.place')->middleware('throttle:10,1');
Route::get('/pedido/{order}', [CheckoutController::class, 'show'])->name('order.show');

// Online payment (Redsys cards + Bizum, PayPal). Return pages only redirect: they never mark an order paid.
Route::get('/pedido/{order}/pagar', [PaymentController::class, 'start'])->name('payment.start')->middleware('throttle:20,1');
Route::post('/pedido/{order}/pagar', [PaymentController::class, 'changeMethod'])->name('payment.method')->middleware('throttle:20,1');
Route::match(['get', 'post'], '/pago/redsys/{payment}/{result}', [PaymentController::class, 'redsysReturn'])
    ->whereIn('result', ['ok', 'ko'])->name('payment.redsys.return');
Route::get('/pago/paypal/{payment}/vuelta', [PaymentController::class, 'paypalReturn'])->name('payment.paypal.return')->middleware('throttle:30,1');
Route::get('/pago/paypal/{payment}/cancelado', [PaymentController::class, 'paypalCancel'])->name('payment.paypal.cancel');

// Invoice PDF for the customer (signed link or own account).
Route::get('/factura/{invoice}', [InvoiceController::class, 'customer'])->name('invoice.download')->middleware('throttle:30,1');

// Newsletter (MKT-04): sign-up with double opt-in, confirmation and unsubscribe links from the e-mails.
Route::post('/boletin', [NewsletterController::class, 'subscribe'])->name('newsletter.subscribe')->middleware('throttle:6,1');
Route::get('/boletin/confirmar/{subscriber}', [NewsletterController::class, 'confirm'])->middleware(['signed', 'throttle:20,1'])->name('newsletter.confirm');
Route::get('/boletin/baja/{subscriber}', [NewsletterController::class, 'unsubscribe'])->middleware(['signed', 'throttle:20,1'])->name('newsletter.unsubscribe');

// One-click unsubscribe from marketing e-mails (signed link in every marketing message).
Route::get('/baja-comunicaciones/{customer:ulid}', MarketingUnsubscribeController::class)
    ->middleware(['signed', 'throttle:20,1'])->name('marketing.unsubscribe');

// Cookie consent (AEPD): the choice is kept in a cookie and logged with the policy version.
Route::post('/cookies/consentimiento', CookieConsentController::class)->name('cookies.consent')->middleware('throttle:30,1');

// Guests only
Route::middleware('guest:web')->prefix('cuenta')->group(function () {
    Route::get('/registro', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/registro', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::get('/acceder', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/acceder', [AuthController::class, 'login']);
    Route::get('/recuperar', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/recuperar', [AuthController::class, 'sendResetLink'])->name('password.email')->middleware('throttle:6,1');
    Route::get('/restablecer/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/restablecer', [AuthController::class, 'resetPassword'])->name('password.store');
});

// Logged-in customers
Route::middleware('auth:web')->prefix('cuenta')->group(function () {
    Route::post('/salir', [AuthController::class, 'logout'])->name('logout');

    Route::get('/verificar', [AuthController::class, 'verificationNotice'])->name('verification.notice');
    Route::get('/verificar/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verificar/reenviar', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')->name('verification.send');

    Route::middleware('verified')->group(function () {
        Route::get('/', [AccountController::class, 'dashboard'])->name('account.dashboard');
        Route::get('/datos', [AccountController::class, 'editProfile'])->name('account.profile');
        Route::put('/datos', [AccountController::class, 'updateProfile'])->name('account.profile.update');
        Route::put('/contrasena', [AccountController::class, 'updatePassword'])->name('account.password.update');

        Route::get('/direcciones', [AccountController::class, 'addresses'])->name('account.addresses');
        Route::get('/direcciones/nueva', [AccountController::class, 'createAddress'])->name('account.addresses.create');
        Route::post('/direcciones', [AccountController::class, 'storeAddress'])->name('account.addresses.store');
        Route::get('/direcciones/{address}', [AccountController::class, 'editAddress'])->name('account.addresses.edit');
        Route::put('/direcciones/{address}', [AccountController::class, 'updateAddress'])->name('account.addresses.update');
        Route::delete('/direcciones/{address}', [AccountController::class, 'destroyAddress'])->name('account.addresses.destroy');

        Route::get('/devoluciones', [ReturnRequestController::class, 'index'])->name('account.returns');
        Route::get('/devoluciones/nueva', [ReturnRequestController::class, 'create'])->name('account.returns.create');
        Route::post('/devoluciones', [ReturnRequestController::class, 'store'])->middleware('throttle:10,1')->name('account.returns.store');
        Route::get('/devoluciones/{returnRequest}', [ReturnRequestController::class, 'show'])->name('account.returns.show');

        Route::post('/pedidos/{order}/repetir', [AccountController::class, 'reorder'])->middleware('throttle:20,1')->name('account.reorder');

        Route::get('/privacidad', [AccountController::class, 'privacy'])->name('account.privacy');
        Route::post('/privacidad/exportar', [AccountController::class, 'exportData'])
            ->middleware('throttle:3,1')->name('account.export');
        Route::delete('/', [AccountController::class, 'destroyAccount'])->name('account.destroy');
    });
});

// Visual page editor: live preview of the staff member's draft (iframe inside the admin).
Route::get('/admin/editor/vista-previa/{page}', PageEditorPreviewController::class)
    ->middleware([SetUpPanel::class.':admin', FilamentAuthenticate::class])
    ->name('admin.page-editor.preview');

// Invoice PDF for staff.
Route::get('/admin/facturas/{invoice}', [InvoiceController::class, 'staff'])
    ->middleware([SetUpPanel::class.':admin', FilamentAuthenticate::class])
    ->name('admin.invoice');

// Order e-mails as the customer sees them (staff only; ?locale=es|ca|en).
Route::get('/admin/pedidos/{order}/correo/{mail}', OrderMailPreviewController::class)
    ->middleware([SetUpPanel::class.':admin', FilamentAuthenticate::class])
    ->name('admin.order-mail.preview');
