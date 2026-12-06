<?php

namespace App\Providers;

use App\Domain\Catalog\Listeners\StripImageMetadata;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Models\Page;
use App\Domain\Customers\Models\Customer;
use App\Domain\Integrations\WebhookObserver;
use App\Domain\Invoices\Listeners\IssueInvoiceForPaidOrder;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Orders\Cart\Cart;
use App\Domain\Orders\Events\OrderPaid;
use App\Domain\Orders\Events\OrderRefunded;
use App\Domain\Orders\Models\Order;
use App\Domain\Staff\Models\Staff;
use App\Domain\Staff\Policies\ActivityPolicy;
use App\Domain\Staff\Policies\RolePolicy;
use App\Domain\Store\Settings\StoreSettings;
use App\Domain\WhatsApp\Agent\AgentModel;
use App\Domain\WhatsApp\Agent\ClaudeAgentModel;
use App\Http\Middleware\PageCache;
use App\Http\View\StoreLayoutComposer;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;
use Spatie\LaravelSettings\Events\SettingsSaved;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One cart per request, so its lines are loaded once even when many views ask for it.
        $this->app->scoped(Cart::class);

        // Same for the shared storefront data: built once per request, reused by every store.* view.
        $this->app->scoped(StoreLayoutComposer::class);

        // WhatsApp assistant: Claude via the Anthropic SDK (tests bind a scripted fake).
        $this->app->bind(AgentModel::class, ClaudeAgentModel::class);

        // Filament imports/exports load the staff member who started them from the queue; without this
        // they look for App\Models\User and every import job fails.
        $this->app->bind(Authenticatable::class, Staff::class);
    }

    /** MAIL-02: the verification and password-reset e-mails of customers use the shop's e-mail layout and language. */
    private function configureCustomerMails(): void
    {
        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => (new MailMessage)
            ->subject(__('Verifica tu correo en :store', ['store' => app(StoreSettings::class)->store_name]))
            ->view('emails.auth.verify', ['url' => $url, 'customer' => $notifiable, 'store' => app(StoreSettings::class)]));

        // The callback is shared with Filament's own ResetPassword (same parent class), so staff get
        // a plain message with the admin panel's reset link instead of the customer template.
        ResetPassword::toMailUsing(fn (object $notifiable, string $token) => $notifiable instanceof Customer
            ? (new MailMessage)
                ->subject(__('Restablece tu contraseña de :store', ['store' => app(StoreSettings::class)->store_name]))
                ->view('emails.auth.reset', [
                    'url' => route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]),
                    'customer' => $notifiable,
                    'store' => app(StoreSettings::class),
                    'minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
                ])
            : (new MailMessage)
                ->subject('Restablecer la contraseña del panel de '.app(StoreSettings::class)->store_name)
                ->line('Hemos recibido una petición para cambiar la contraseña de tu cuenta del panel de administración.')
                ->action('Elegir una contraseña nueva', Filament::getPanel('admin')->getResetPasswordUrl($token, $notifiable))
                ->line('El enlace caduca en '.(int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60).' minutos. Si no lo has pedido, ignora este correo.'));
    }

    public function boot(): void
    {
        $this->configureSafety();
        $this->configureAuthorization();
        $this->configureAuditing();
        $this->configureStorefront();
        $this->configureApi();
        $this->configureCustomerMails();

        // Uploaded photos lose their EXIF data (GPS, phone model) before thumbnails are made.
        Event::listen(MediaHasBeenAddedEvent::class, StripImageMetadata::class);

        // Invoices: issued when an order is paid; a corrective invoice for every refund.
        Event::listen(OrderPaid::class, IssueInvoiceForPaidOrder::class);
        Event::listen(OrderRefunded::class, IssueInvoiceForPaidOrder::class);

        // Dates are stored in UTC and shown to staff in Spanish time.
        FilamentTimezone::set('Europe/Madrid');
    }

    /** REST API for outside systems: 120 requests a minute per API key; webhooks on catalog and order changes. */
    private function configureApi(): void
    {
        RateLimiter::for('api-clients', fn (Request $request) => Limit::perMinute(120)
            ->by('api-client:'.($request->user()?->getKey() ?? $request->ip())));

        Product::observe(WebhookObserver::class);
        ProductVariant::observe(WebhookObserver::class);
        Order::observe(WebhookObserver::class);
    }

    private function configureStorefront(): void
    {
        View::composer('store.*', StoreLayoutComposer::class);

        // Menu, footer and sitemap are cached; refresh them as soon as staff change something.
        $flush = function (): void {
            Cache::forget('store.menu');
            foreach (array_keys((array) config('app.available_locales')) as $locale) {
                Cache::forget('store.footer.'.$locale);
            }
            Cache::forget('store.page-slugs');
            Cache::forget('sitemap.xml');
            Cache::forget('store.campaign');
            PageCache::flush();
            // Department covers on the home page (BlockRenderer), one key per category.
            foreach (Category::query()->pluck('id') as $id) {
                Cache::forget("store.category-cover.{$id}");
            }
        };

        foreach ([Category::class, Page::class, Product::class, ProductVariant::class, Brand::class, Campaign::class] as $model) {
            $model::saved($flush);
            $model::deleted($flush);
        }

        // Shop data, texts, delivery prices, cookie tags… appear on every page.
        Event::listen(SettingsSaved::class, fn () => PageCache::flush());
    }

    private function configureSafety(): void
    {
        $production = $this->app->isProduction();

        // Catch lazy loading, discarded attributes and missing attributes during development.
        Model::shouldBeStrict(! $production);

        // Block migrate:fresh / db:wipe on the live database.
        DB::prohibitDestructiveCommands($production);

        if ($production) {
            URL::forceHttps();
        }

        Password::defaults(fn () => $production
            ? Password::min(12)->letters()->numbers()->uncompromised()
            : Password::min(8));
    }

    private function configureAuthorization(): void
    {
        // Owners get every dotted permission ("products.view", ...).
        // Policy-level rules (e.g. "cannot delete yourself") still apply to them.
        Gate::before(function ($user, string $ability) {
            if ($user instanceof Staff && str_contains($ability, '.') && $user->isOwner()) {
                return true;
            }

            return null;
        });

        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
    }

    private function configureAuditing(): void
    {
        Event::listen(function (Login $event): void {
            if ($event->guard !== Staff::GUARD || ! $event->user instanceof Staff) {
                return;
            }

            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

            activity('auth')
                ->causedBy($event->user)
                ->performedOn($event->user)
                ->withProperties([
                    'ip' => request()->ip(),
                    'user_agent' => substr((string) request()->userAgent(), 0, 255),
                ])
                ->event('login')
                ->log('Inicio de sesión');
        });
    }
}
