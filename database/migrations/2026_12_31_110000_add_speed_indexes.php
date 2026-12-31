<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lists and scheduled jobs filter on these columns; foreign keys are indexed by MySQL already. */
return new class extends Migration
{
    private const INDEXES = ['services' => ['status', 'created_at'], 'payment_attempts' => ['status', 'created_at'], 'notification_logs' => ['status', 'created_at'], 'topup_requests' => ['status', 'created_at']];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->index($columns));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($columns));
        }
    }
};
