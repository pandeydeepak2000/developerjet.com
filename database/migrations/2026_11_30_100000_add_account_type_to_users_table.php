<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal or Business customer account (owner request 2026-11-30), additive. Business accounts in India must give a
 * GSTIN (existing `gstin` column); outside India an optional tax / VAT ID is stored in `tax_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type', 10)->default('personal')->after('phone');
            $table->string('tax_id', 40)->nullable()->after('gstin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['account_type', 'tax_id']);
        });
    }
};
