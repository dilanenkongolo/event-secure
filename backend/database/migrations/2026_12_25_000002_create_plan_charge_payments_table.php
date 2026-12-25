<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement en ligne des frais de formule (Premium, abonnement) par l'agrégateur.
 * Même garanties que les paiements de commandes : montant figé, idempotence,
 * vérification serveur à serveur, un seul encaissement par frais.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_charge_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('plan_charge_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete(); // organisateur qui paie
            $table->string('gateway', 30);
            $table->string('method_code', 30);
            $table->string('transaction_id', 64);
            $table->string('idempotency_key', 100)->unique();
            $table->bigInteger('amount');               // montant débité (CDF chez CinetPay RDC)
            $table->char('currency', 3);
            $table->bigInteger('charge_amount');        // montant du frais (USD)
            $table->char('charge_currency', 3);
            $table->foreignId('exchange_rate_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('exchange_rate_scaled')->nullable();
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
        });

        DB::statement(<<<'SQL'
            ALTER TABLE plan_charge_payments
                ADD CONSTRAINT plan_charge_payments_status_check CHECK (status IN ('INITIATED','PENDING','SUCCEEDED','FAILED','DISPUTED')),
                ADD CONSTRAINT plan_charge_payments_currency_check CHECK (currency IN ('CDF','USD') AND charge_currency IN ('CDF','USD')),
                ADD CONSTRAINT plan_charge_payments_amount_check CHECK (amount > 0 AND charge_amount > 0),
                ADD CONSTRAINT plan_charge_payments_conversion_check CHECK (
                    (currency = charge_currency AND amount = charge_amount AND exchange_rate_id IS NULL)
                    OR (currency <> charge_currency AND exchange_rate_id IS NOT NULL AND exchange_rate_scaled > 0)),
                ADD CONSTRAINT plan_charge_payments_paid_check CHECK (status <> 'SUCCEEDED' OR paid_at IS NOT NULL)
            SQL);

        // Un seul encaissement par frais, garanti par la base
        DB::statement("CREATE UNIQUE INDEX plan_charge_payments_one_success ON plan_charge_payments (plan_charge_id) WHERE status = 'SUCCEEDED'");

        // Journal des notifications : rattachement à un paiement de frais
        Schema::table('payment_events', function (Blueprint $table) {
            $table->foreignId('plan_charge_payment_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_charge_payment_id');
        });
        Schema::dropIfExists('plan_charge_payments');
    }
};
