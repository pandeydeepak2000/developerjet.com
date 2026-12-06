<?php

use App\Http\Controllers\McpController;
use App\Models\McpConnection;
use Illuminate\Support\Facades\Route;

/*
 | MCP endpoint for AI assistants (Claude, ChatGPT, Cline, Claude Code …). Loaded WITHOUT the `web` middleware group
 | (see bootstrap/app.php): no session, cookies or CSRF — every request authenticates with its own token.
 | Rate limits are applied inside the controller (per connection, and per IP for failed tokens).
 */
Route::match(['GET', 'POST', 'DELETE'], '/mcp', [McpController::class, 'handle'])->name('mcp.endpoint');
Route::match(['GET', 'POST', 'DELETE'], '/mcp/{token}', [McpController::class, 'handle'])
    ->where('token', McpConnection::TOKEN_PATTERN)->name('mcp.endpoint.token');
