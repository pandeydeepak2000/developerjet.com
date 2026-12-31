{{--
    Cookie bar (owner rule 2026-12-30): one small bar, two buttons. The answer is kept for one year in the first-party
    cookie "dj_cookies". Google Tag Manager and everything inside it loads only after "Accept" (partials/google-tag).
--}}
<div class="dj-cookies" data-cookie-bar role="region" aria-label="Cookies" hidden>
    <p>We use cookies to run this website. <a href="{{ route('privacy') }}#cookies">Privacy policy</a></p>
    <div class="dj-cookies__actions">
        <button type="button" data-cookies="rejected">Reject all cookies</button>
        <button type="button" data-cookies="accepted">Accept all cookies</button>
    </div>
</div>
<script>
    (() => {
        const bar = document.querySelector('[data-cookie-bar]');
        if (/(?:^|; )dj_cookies=(accepted|rejected)/.test(document.cookie)) return bar.remove();
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        // The page gets the same room at its end, so the bar never hides the footer.
        const room = () => document.documentElement.style.setProperty('--dj-cookies-h', (bar.isConnected ? bar.offsetHeight : 0) + 'px');
        bar.hidden = false;
        room();
        addEventListener('resize', room);
        bar.addEventListener('click', (event) => {
            const choice = event.target.closest('[data-cookies]')?.dataset.cookies;
            if (!choice) return;
            document.cookie = 'dj_cookies=' + choice + '; path=/; max-age=31536000; SameSite=Lax' + secure;
            if (choice === 'accepted') {
                window.djLoadTag?.();
            } else {
                // Analytics cookies from an earlier visit go as well.
                document.cookie.split('; ').map((c) => c.split('=')[0]).filter((n) => /^_(ga|gid|gat|gcl|fbp|clck|clsk)/.test(n)).forEach((name) => {
                    ['', location.hostname, '.' + location.hostname.replace(/^www\./, '')].forEach((d) => { document.cookie = name + '=; path=/; max-age=0' + (d ? '; domain=' + d : ''); });
                });
            }
            bar.remove();
            room();
        });
    })();
</script>
