@props(['force' => false])
{{-- reCAPTCHA v2 box; prints nothing while it is switched off in Admin → Settings. --}}
@php $recaptcha = app(\App\Services\Recaptcha::class); @endphp
@if ($force || $recaptcha->enabled())
    <div class="g-recaptcha" data-sitekey="{{ $recaptcha->siteKey() }}" style="margin:14px 0;min-height:78px"></div>
    @error(\App\Services\Recaptcha::FIELD)<p class="field-error" role="alert">{{ $message }}</p>@enderror
    <noscript><p class="field-error">Please turn on JavaScript to complete the “I’m not a robot” check.</p></noscript>
    @once<script src="https://www.google.com/recaptcha/api.js" async defer></script>@endonce
@endif
