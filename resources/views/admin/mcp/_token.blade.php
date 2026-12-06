@if ($newToken)
    <section class="admin-card admin-note admin-note-warn" aria-live="polite">
        <h2>Token for "{{ $newToken['connection']->name }}" — shown once</h2>
        <p>Copy it now and give it to the customer over a secure channel. Only a fingerprint is stored.</p>
        <p><code data-mcp-token>{{ $newToken['token'] }}</code> <button type="button" class="admin-link-btn" data-copy-text="{{ $newToken['token'] }}">Copy</button></p>
        <details><summary>Setup instructions for the customer</summary>
            @include('partials.mcp-setup', [
                'bearer' => $newToken['endpoints']['bearer'], 'url' => $newToken['endpoints']['url'], 'token' => $newToken['token'],
                'allowUrl' => $newToken['connection']->allow_url_token, 'open' => $newToken['connection']->client,
            ])
        </details>
    </section>
@endif
