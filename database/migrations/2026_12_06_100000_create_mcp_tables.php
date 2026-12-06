<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MCP connections (one customer each, Claude / ChatGPT) and their request log (additive).
 * Only the SHA-256 of a token is stored; the plain token is shown once. Logs never contain tokens or message bodies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('client', 20)->default('other'); // claude | chatgpt | cline | claude_code | other (setup help only)
            $table->string('token_hash', 64)->unique();
            $table->string('token_prefix', 16);
            $table->json('scopes');
            $table->string('status', 15)->default('active'); // active | suspended | revoked
            $table->string('status_reason', 255)->nullable();
            $table->boolean('allow_url_token')->default(true);
            $table->json('ip_allowlist')->nullable();
            $table->unsignedSmallInteger('rate_limit_per_minute')->default(60);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->string('last_client', 120)->nullable();
            $table->unsignedBigInteger('request_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('mcp_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mcp_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 60)->nullable();
            $table->string('tool', 60)->nullable();
            $table->string('status', 15); // ok | error | denied | unauthorized | rate_limited | invalid
            $table->unsignedSmallInteger('http_status')->default(200);
            $table->string('error_message', 255)->nullable();
            $table->json('arguments')->nullable(); // sanitised: long text replaced by its length
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('client_name', 120)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['mcp_connection_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_request_logs');
        Schema::dropIfExists('mcp_connections');
    }
};
