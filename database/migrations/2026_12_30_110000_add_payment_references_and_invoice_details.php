<?php

use App\Models\PaymentReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wallet and invoice rules of 2026-12-30 (additive only; existing invoices keep their number, date and amounts):
 *  - payment_references: every transaction ID / UTR typed by staff (or read from a blockchain) can be used once only.
 *  - wallet_transactions.transaction_id: the ID clients and staff can search for.
 *  - invoices: proforma number, GST / normal type, GST rate and its CGST/SGST/IGST split (reports only), notes.
 *  - invoice_items: the order line and the period behind each line of text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_references', function (Blueprint $table) {
            $table->id();
            $table->string('reference_key', 160)->unique(); // letters and digits only, upper case
            $table->string('reference', 160);               // as typed
            $table->string('method', 30);
            $table->unsignedBigInteger('amount_minor');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('used_for', 30);                 // wallet_topup | wallet_adjustment | order
            $table->unsignedBigInteger('used_for_id')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->string('transaction_id', 160)->nullable()->index();
        });

        Schema::table('topup_requests', function (Blueprint $table) {
            $table->string('method', 30)->nullable();
            $table->string('transaction_id', 160)->nullable();
            $table->unsignedBigInteger('credited_minor')->nullable(); // what really arrived
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('proforma_number', 40)->nullable()->unique();
            $table->string('tax_type', 10)->nullable(); // gst | normal | NULL = issued before 2026-12-30
            $table->unsignedInteger('tax_rate_bp')->nullable(); // 1800 = 18.00%
            $table->json('tax_split')->nullable(); // cgst / sgst / igst: reports only, never printed
            $table->text('notes')->nullable();
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('custom_text')->default(false); // staff wrote the text: never rebuild it
        });

        // Transaction IDs already used for manual adjustments stay used.
        DB::table('wallet_transactions')->where('reference', 'like', 'adjust:%')->orderBy('id')->chunk(200, function ($rows) {
            foreach ($rows as $row) {
                $reference = mb_substr($row->reference, 7);
                $key = PaymentReference::key($reference);
                if ($key === '') {
                    continue;
                }
                DB::table('payment_references')->insertOrIgnore([
                    'reference_key' => $key, 'reference' => $reference, 'method' => 'manual', 'amount_minor' => $row->amount_minor,
                    'user_id' => DB::table('wallets')->where('id', $row->wallet_id)->value('user_id'),
                    'used_for' => 'wallet_adjustment', 'used_for_id' => $row->id, 'actor_id' => $row->actor_id,
                    'created_at' => $row->created_at, 'updated_at' => $row->created_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_item_id');
            $table->dropColumn('custom_text');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['proforma_number']);
            $table->dropColumn(['proforma_number', 'tax_type', 'tax_rate_bp', 'tax_split', 'notes']);
        });
        Schema::table('topup_requests', function (Blueprint $table) {
            $table->dropColumn(['method', 'transaction_id', 'credited_minor']);
        });
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropIndex(['transaction_id']);
            $table->dropColumn('transaction_id');
        });
        Schema::dropIfExists('payment_references');
    }
};
