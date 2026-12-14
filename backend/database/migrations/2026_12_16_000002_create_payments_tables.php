<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();    // ORANGE_MONEY, VISA…
            $table->string('name', 60);
            $table->string('provider', 30);          // agrégateur qui encaisse (cinetpay)
            $table->string('channel', 20);           // MOBILE_MONEY | CREDIT_CARD
            $table->jsonb('currencies');             // ["CDF","USD"]
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 30);           // adaptateur réellement utilisé (cinetpay, fake)
            $table->string('method_code', 30);
            $table->string('transaction_id', 64);
            $table->string('idempotency_key', 100)->unique();
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->string('status', 20)->default('INITIATED');
            $table->string('gateway_status', 60)->nullable();
            $table->text('payment_url')->nullable();
            $table->string('payer_phone_masked', 30)->nullable();
            $table->string('operator_reference', 100)->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampsTz();

            $table->unique(['gateway', 'transaction_id']);
            $table->index(['status', 'created_at']);
            $table->index('order_id');
        });

        // Un seul paiement encaissé par commande, garanti par la base
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX payments_one_success_per_order
                ON payments (order_id) WHERE status IN ('SUCCEEDED','REFUNDED')
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payments
                ADD CONSTRAINT payments_status_check CHECK (status IN ('INITIATED','PENDING','SUCCEEDED','FAILED','DISPUTED','REFUNDED')),
                ADD CONSTRAINT payments_currency_check CHECK (currency IN ('CDF','USD')),
                ADD CONSTRAINT payments_amount_check CHECK (amount > 0)
            SQL);

        // Journal brut des notifications reçues (preuve, enquête) ; aucune donnée de carte n'y transite
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 30);
            $table->jsonb('headers');
            $table->jsonb('payload');
            $table->boolean('signature_valid');
            $table->string('ip', 45)->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->string('processing_result', 60)->nullable();

            $table->index(['gateway', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_methods');
    }
};
