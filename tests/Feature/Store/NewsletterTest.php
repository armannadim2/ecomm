<?php

use App\Domain\Catalog\Actions\PublishProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Actions\SendNewsletter;
use App\Domain\Marketing\Mail\NewsletterConfirmation;
use App\Domain\Marketing\Mail\NewsletterEdition;
use App\Domain\Marketing\Models\Newsletter;
use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Domain\Shared\Exceptions\DomainRuleException;
use App\Domain\Staff\Models\Staff;
use App\Filament\Resources\Newsletters\Pages\CreateNewsletter;
use App\Filament\Resources\Newsletters\Pages\EditNewsletter;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(fn () => Mail::fake());

function subscriber(string $email, bool $confirmed = true, string $locale = 'es'): NewsletterSubscriber
{
    $s = NewsletterSubscriber::query()->create(['email' => $email, 'locale' => $locale]);
    $s->forceFill(['confirmed_at' => $confirmed ? now() : null])->save();

    return $s->fresh();
}

it('sends a confirmation e-mail and subscribes nobody until the link is opened', function () {
    post('/boletin', ['newsletter_email' => 'Ana@Example.test', 'newsletter_consent' => '1'])
        ->assertRedirect()->assertSessionHas('newsletter_status');

    $s = NewsletterSubscriber::query()->sole();
    expect($s->email)->toBe('ana@example.test')->and($s->confirmed_at)->toBeNull()->and($s->isActive())->toBeFalse();
    Mail::assertQueued(NewsletterConfirmation::class, fn ($m) => $m->hasTo('ana@example.test'));

    get(URL::temporarySignedRoute('newsletter.confirm', now()->addDay(), ['subscriber' => $s->ulid]))
        ->assertOk()->assertSee('Suscripción confirmada');
    expect($s->fresh()->isActive())->toBeTrue();
});

it('needs the consent box, a valid e-mail and ignores bots', function () {
    post('/boletin', ['newsletter_email' => 'ana@example.test'])->assertSessionHasErrors('newsletter_consent');
    post('/boletin', ['newsletter_email' => 'no-es-un-correo', 'newsletter_consent' => '1'])->assertSessionHasErrors('newsletter_email');
    post('/boletin', ['newsletter_email' => 'bot@example.test', 'newsletter_consent' => '1', 'website' => 'http://spam'])->assertRedirect();

    expect(NewsletterSubscriber::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('answers the same for an address that is already subscribed and does not e-mail it again', function () {
    subscriber('ana@example.test');

    post('/boletin', ['newsletter_email' => 'ana@example.test', 'newsletter_consent' => '1'])->assertSessionHas('newsletter_status');

    Mail::assertNothingQueued();
});

it('does not resend the confirmation within ten minutes but does after unsubscribing', function () {
    post('/boletin', ['newsletter_email' => 'ana@example.test', 'newsletter_consent' => '1']);
    post('/boletin', ['newsletter_email' => 'ana@example.test', 'newsletter_consent' => '1']);
    Mail::assertQueued(NewsletterConfirmation::class, 1);

    $s = NewsletterSubscriber::query()->sole();
    $s->forceFill(['confirmed_at' => now(), 'unsubscribed_at' => now(), 'confirmation_sent_at' => now()->subHour()])->save();

    post('/boletin', ['newsletter_email' => 'ana@example.test', 'newsletter_consent' => '1']);
    Mail::assertQueued(NewsletterConfirmation::class, 2);
    expect($s->fresh()->isActive())->toBeFalse(); // has to confirm again
});

it('rejects tampered confirmation and unsubscribe links', function () {
    $s = subscriber('ana@example.test', confirmed: false);

    get('/boletin/confirmar/'.$s->ulid)->assertForbidden();
    expect($s->fresh()->confirmed_at)->toBeNull();

    $active = subscriber('luis@example.test');
    get('/boletin/baja/'.$active->ulid)->assertForbidden();
    expect($active->fresh()->unsubscribed_at)->toBeNull();
});

it('unsubscribes with one click', function () {
    $s = subscriber('ana@example.test');

    get(URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $s->ulid]))->assertOk()->assertSee('Te has dado de baja');

    expect($s->fresh()->isActive())->toBeFalse();
});

it('sends an edition only to confirmed subscribers, in their language, and only once', function () {
    $product = Product::factory()->sellable(priceCents: 1500, stock: 3)->create(['name' => 'Sartén antiadherente']);
    app(PublishProduct::class)->handle($product);
    subscriber('ana@example.test', locale: 'ca');
    subscriber('luis@example.test');
    subscriber('pendiente@example.test', confirmed: false);
    $out = subscriber('baja@example.test');
    $out->forceFill(['unsubscribed_at' => now()])->save();

    $newsletter = Newsletter::query()->create([
        'subject' => 'Novedades de primavera', 'headline' => 'Llega la primavera', 'feature_title' => 'Balcones en flor',
        'feature_body' => 'Macetas de terracota', 'product_ulids' => [$product->ulid],
    ]);

    expect(app(SendNewsletter::class)->handle($newsletter))->toBe(2);

    Mail::assertQueued(NewsletterEdition::class, 2);
    Mail::assertQueued(NewsletterEdition::class, function (NewsletterEdition $m) {
        $html = $m->render();

        return $m->hasTo('ana@example.test') && $m->locale === 'ca'
            && str_contains($html, 'Llega la primavera') && str_contains($html, 'Sartén antiadherente') && str_contains($html, '/boletin/baja/');
    });
    expect($newsletter->fresh())->status->toBe('sent')->recipients_count->toBe(2);
    expect(fn () => app(SendNewsletter::class)->handle($newsletter->fresh()))->toThrow(DomainRuleException::class);
});

it('lets staff write, test and send a newsletter from the admin; only managers can send', function () {
    Filament::setCurrentPanel('admin');
    subscriber('ana@example.test');

    actingAs(staffWithRole('Contenido'), Staff::GUARD);
    Livewire::test(CreateNewsletter::class)
        ->fillForm(['subject' => 'Rebajas', 'headline' => 'Empiezan las rebajas'])
        ->call('create')->assertHasNoFormErrors();
    $newsletter = Newsletter::query()->sole();

    Livewire::test(EditNewsletter::class, ['record' => $newsletter->getRouteKey()])
        ->assertActionHidden('send')
        ->callAction('sendTest', ['email' => 'prueba@example.test']);
    Mail::assertQueued(NewsletterEdition::class, fn ($m) => $m->hasTo('prueba@example.test') && $m->test);
    expect($newsletter->fresh()->isSent())->toBeFalse();

    actingAs(staffWithRole('Gerente'), Staff::GUARD);
    Livewire::test(EditNewsletter::class, ['record' => $newsletter->getRouteKey()])
        ->assertActionVisible('send')
        ->callAction('send');

    expect($newsletter->fresh())->status->toBe('sent')->recipients_count->toBe(1);
    Mail::assertQueued(NewsletterEdition::class, fn ($m) => $m->hasTo('ana@example.test') && ! $m->test);

    // A sent edition is history: it cannot be opened for editing any more.
    Livewire::test(EditNewsletter::class, ['record' => $newsletter->getRouteKey()])->assertForbidden();
});

it('shows the sign-up form in the footer of the shop', function () {
    get(route('store.home'))->assertOk()->assertSee(route('newsletter.subscribe'), false)->assertSee('name="newsletter_consent"', false);
});

it('sends the customer verification and password-reset e-mails in the shop layout (MAIL-02)', function () {
    $customer = Customer::factory()->create(['first_name' => 'Marta']);

    $verify = (new VerifyEmail)->toMail($customer);
    $html = view($verify->view, $verify->viewData)->render();
    expect($verify->subject)->toContain('Verifica tu correo')
        ->and($html)->toContain('Marta')->toContain('/cuenta/verificar/')->toContain('Verificar mi correo');

    $reset = (new ResetPassword('tok123'))->toMail($customer);
    $html = view($reset->view, $reset->viewData)->render();
    expect($html)->toContain('/cuenta/restablecer/tok123')->toContain(rawurlencode($customer->email))->toContain('minutos');

    app()->setLocale('ca');
    $catalan = (new VerifyEmail)->toMail($customer);
    expect(view($catalan->view, $catalan->viewData)->render())->toContain('Verifica el teu correu');
});
