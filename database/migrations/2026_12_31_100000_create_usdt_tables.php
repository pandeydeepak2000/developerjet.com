<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** USDT payments: what a client was asked to send, every transfer that arrived, and how far each address was read. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usdt_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 10);              // topup | order
            $table->string('network', 10);              // trc20 | bep20
            $table->string('address', 64);              // ours, as it was when the request was made
            $table->unsignedBigInteger('amount_minor'); // INR paise
            $table->unsignedBigInteger('rate_minor');   // paise for 1 USD, fixed for this request
            $table->unsignedBigInteger('expected_micro'); // USDT x 1,000,000
            $table->string('amount_key', 60)->nullable()->unique(); // one exact amount per open request per network
            $table->string('status', 12)->default('waiting')->index(); // waiting | expired | credited
            $table->string('client_tx', 70)->nullable(); // only a hint for staff; never credits anything
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('match_until')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->unsignedBigInteger('credited_minor')->nullable();
            $table->string('credited_to', 10)->nullable(); // wallet | order
            $table->timestamps();
        });

        Schema::create('usdt_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('network', 10);
            $table->string('address', 64);
            $table->string('tx_hash', 70);
            $table->unsignedInteger('log_index');
            $table->string('from_address', 64)->nullable();
            $table->string('units', 80); // whole number in the token's smallest unit
            $table->timestamp('block_time')->nullable();
            $table->string('status', 12)->default('review')->index(); // credited | review | rejected
            $table->foreignId('usdt_request_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('credited_minor')->nullable();
            $table->string('note', 250)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['network', 'tx_hash', 'log_index']);
        });

        Schema::create('usdt_scans', function (Blueprint $table) {
            $table->id();
            $table->string('network', 10);
            $table->string('address', 64);
            $table->string('cursor', 40)->nullable(); // TRC20: milliseconds; BEP20: block number
            $table->timestamp('read_until')->nullable();
            $table->timestamp('last_ok_at')->nullable();
            $table->string('last_error', 250)->nullable();
            $table->timestamps();
            $table->unique(['network', 'address']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usdt_scans');
        Schema::dropIfExists('usdt_transfers');
        Schema::dropIfExists('usdt_requests');
    }
};
