{{--
    How to plug a DeveloperJet MCP connection into each AI app.
    $bearer: endpoint for header auth; $url: endpoint with the token in the path; $token: plain token or placeholder;
    $allowUrl: whether the URL form is enabled for this connection; $open: client key to show expanded (optional).
--}}
@php
    $open = $open ?? null;
    $cline = json_encode(['mcpServers' => ['developerjet' => [
        'type' => 'streamableHttp',
        'url' => $bearer,
        'headers' => ['Authorization' => 'Bearer '.$token],
        'disabled' => false,
        'timeout' => 60,
    ]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    $claudeCode = 'claude mcp add --transport http developerjet '.$bearer.' --header "Authorization: Bearer '.$token.'"';
    $desktop = json_encode(['mcpServers' => ['developerjet' => [
        'command' => 'npx',
        'args' => ['-y', 'mcp-remote', $bearer, '--header', 'Authorization:Bearer '.$token],
    ]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
@endphp
<div class="mcp-setup">
    <details class="mcp-setup__item" @if ($open === 'cline') open @endif>
        <summary><strong>Cline (VS Code)</strong> <small>header token</small></summary>
        <ol>
            <li>In VS Code open the Cline panel → <em>MCP Servers</em> → <em>Installed</em> → <em>Configure MCP Servers</em>.</li>
            <li>Paste this into <code>cline_mcp_settings.json</code> (merge it with any servers already there) and save.</li>
        </ol>
        <pre class="mcp-code"><code>{{ $cline }}</code></pre>
        <button type="button" class="link-btn" data-copy-text="{{ $cline }}">Copy</button>
        <p class="muted small">"developerjet" should turn green. Then ask Cline: <em>"Use DeveloperJet to list my services."</em></p>
    </details>

    <details class="mcp-setup__item" @if ($open === 'claude_code') open @endif>
        <summary><strong>Claude Code</strong> <small>header token</small></summary>
        <pre class="mcp-code"><code>{{ $claudeCode }}</code></pre>
        <button type="button" class="link-btn" data-copy-text="{{ $claudeCode }}">Copy</button>
        <p class="muted small">Then run <code>/mcp</code> inside Claude Code to check it is connected.</p>
    </details>

    <details class="mcp-setup__item" @if ($open === 'claude') open @endif>
        <summary><strong>Claude (claude.ai / Claude Desktop)</strong> <small>URL with token</small></summary>
        @if ($allowUrl)
            <ol>
                <li>Claude → <em>Settings</em> → <em>Connectors</em> → <em>Add custom connector</em>.</li>
                <li>Name: <strong>DeveloperJet</strong>. Remote MCP server URL:</li>
            </ol>
            <div class="cred-rows"><div class="cred-row"><span>URL</span><code>{{ $url }}</code><button type="button" class="link-btn" data-copy-text="{{ $url }}">Copy</button></div></div>
            <p class="muted small">Leave the OAuth fields empty. Treat this URL like a password: anyone with it can read your account.</p>
        @else
            <p class="muted small">This connector only accepts the token in a header, so use Claude Desktop's config file with <code>mcp-remote</code>:</p>
            <pre class="mcp-code"><code>{{ $desktop }}</code></pre>
            <button type="button" class="link-btn" data-copy-text="{{ $desktop }}">Copy</button>
        @endif
    </details>

    <details class="mcp-setup__item" @if ($open === 'chatgpt') open @endif>
        <summary><strong>ChatGPT</strong> <small>URL with token</small></summary>
        @if ($allowUrl)
            <ol>
                <li>ChatGPT → <em>Settings</em> → <em>Apps &amp; Connectors</em> → <em>Advanced settings</em> → turn on <em>Developer mode</em>.</li>
                <li><em>Create</em> a connector. MCP server URL below, Authentication: <strong>No authentication</strong>.</li>
            </ol>
            <div class="cred-rows"><div class="cred-row"><span>URL</span><code>{{ $url }}</code><button type="button" class="link-btn" data-copy-text="{{ $url }}">Copy</button></div></div>
        @else
            <p class="muted small">ChatGPT needs the token inside the URL. Create a connector with <strong>"Allow token in the URL"</strong> ticked.</p>
        @endif
    </details>

    <details class="mcp-setup__item" @if ($open === 'other') open @endif>
        <summary><strong>Any other MCP client</strong> <small>Streamable HTTP</small></summary>
        <div class="cred-rows">
            <div class="cred-row"><span>Endpoint</span><code>{{ $bearer }}</code><button type="button" class="link-btn" data-copy-text="{{ $bearer }}">Copy</button></div>
            <div class="cred-row"><span>Header</span><code>Authorization: Bearer {{ $token }}</code><button type="button" class="link-btn" data-copy-text="Authorization: Bearer {{ $token }}">Copy</button></div>
        </div>
        <p class="muted small">Transport: Streamable HTTP (POST, JSON responses). Protocol versions {{ implode(', ', config('mcp.protocol_versions')) }}.</p>
    </details>
</div>
