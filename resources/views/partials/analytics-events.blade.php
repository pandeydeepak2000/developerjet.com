{{-- Conversion events queued by controllers (App\Support\Analytics), pushed to GTM's dataLayer once. No personal data. --}}
@php($analyticsEvents = \App\Support\Analytics::pull())
@if ($analyticsEvents)
    <script>
        window.dataLayer = window.dataLayer || [];
        @foreach ($analyticsEvents as $analyticsEvent)
            @if (isset($analyticsEvent['ecommerce'])) window.dataLayer.push({ ecommerce: null }); @endif
            window.dataLayer.push({!! json_encode($analyticsEvent, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!});
        @endforeach
    </script>
@endif
