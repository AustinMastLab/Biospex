{{--
    Cloudflare Turnstile bot check for a public form (App\Rules\Turnstile checks its token on the server).
    Managed mode: most visitors see only a short automatic check. The site key is public and comes from
    config('services.turnstile.site_key'); locally and in tests it is one of Cloudflare's test keys.
--}}
<div class="form-group text-center">
    <div class="cf-turnstile d-inline-block" data-sitekey="{{ config('services.turnstile.site_key') }}"
         data-theme="light" data-language="auto"></div>
    @error(\App\Rules\Turnstile::FIELD)
        <span class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
    @enderror
</div>
@once
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endonce
