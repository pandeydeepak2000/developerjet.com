<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hosted-page gateways (Dodo Payments, 2026-11-30) return a checkout link per session. It is kept on the attempt so the
 * customer can reopen the same session instead of creating a new one on every visit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table) {
            $table->string('checkout_url', 1000)->nullable()->after('gateway_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table) {
            $table->dropColumn('checkout_url');
        });
    }
};
