{{-- Newsletter sign-up (MKT-04), double opt-in. Shown in the footer of every page. --}}
<div class="border-b border-outline-variant/60 bg-surface py-8">
    <div class="mx-auto flex max-w-[1280px] flex-col gap-4 px-4 md:flex-row md:items-center md:justify-between lg:px-12">
        <div class="max-w-md">
            <h2 class="flex items-center gap-2 text-lg font-extrabold text-primary">@svg('heroicon-o-envelope', 'size-6 text-secondary') {{ __('Boletín de novedades y ofertas') }}</h2>
            <p class="mt-1 text-sm text-on-surface-variant">{{ __('Una vez al mes, sin spam. Te escribimos solo si confirmas tu correo.') }}</p>
        </div>
        <form method="post" action="{{ route('newsletter.subscribe') }}" class="flex w-full max-w-xl flex-col gap-2" id="boletin">
            @csrf
            <div class="flex gap-2">
                <label for="newsletter-email" class="sr-only">{{ __('Tu correo electrónico') }}</label>
                <input id="newsletter-email" type="email" name="newsletter_email" value="{{ old('newsletter_email') }}" required maxlength="190" autocomplete="email"
                       placeholder="{{ __('Tu correo electrónico') }}"
                       class="min-w-0 flex-1 rounded-xl border border-outline-variant bg-white px-3.5 py-2.5 text-sm text-primary placeholder:text-outline focus:border-secondary focus:outline-none" @error('newsletter_email') aria-invalid="true" @enderror>
                <button type="submit" class="rounded-xl bg-secondary px-5 py-2.5 text-sm font-bold text-white shadow-cta transition-colors hover:bg-secondary-hover">{{ __('Suscribirme') }}</button>
            </div>
            {{-- Honeypot --}}
            <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
            <label class="flex items-start gap-2 text-xs text-on-surface-variant">
                <input type="checkbox" name="newsletter_consent" value="1" required class="mt-0.5 size-4 shrink-0 accent-secondary">
                <span>{{ __('Acepto recibir el boletín por correo y la política de privacidad. Puedo darme de baja cuando quiera.') }}</span>
            </label>
            @if (session('newsletter_status'))
                <p class="text-sm font-semibold text-success" role="status">{{ session('newsletter_status') }}</p>
            @endif
            @if ($errors->hasAny(['newsletter_email', 'newsletter_consent']))
                <p class="text-sm font-semibold text-error" role="alert">{{ $errors->first('newsletter_email') ?: $errors->first('newsletter_consent') }}</p>
            @endif
        </form>
    </div>
</div>
