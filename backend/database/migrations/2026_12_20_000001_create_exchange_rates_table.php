<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conversion de devise au paiement : CinetPay RDC n'encaisse qu'en francs congolais.
 * Une commande en USD reste en USD ; son paiement est débité en CDF au taux du moment,
 * figé dans la tentative de paiement (preuve du montant réclamé au client).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Historique des taux : jamais modifié, un nouveau taux est une nouvelle ligne
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('base', 3);                 // USD
            $table->char('quote', 3);                // CDF
            $table->bigInteger('rate_scaled');       // unités de « quote » pour 1 « base », × 10 000
            $table->string('source', 30);            // manual | command | seed
            $table->timestampTz('effective_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['base', 'quote', 'effective_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE exchange_rates
                ADD CONSTRAINT exchange_rates_currencies_check CHECK (base IN ('CDF','USD') AND quote IN ('CDF','USD') AND base <> quote),
                ADD CONSTRAINT exchange_rates_rate_check CHECK (rate_scaled > 0)
            SQL);

        Schema::table('payments', function (Blueprint $table) {
            $table->bigInteger('order_amount')->nullable();
            $table->char('order_currency', 3)->nullable();
            $table->foreignId('exchange_rate_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('exchange_rate_scaled')->nullable();
        });

        // Paiements existants : débités dans la devise de la commande
        DB::statement(<<<'SQL'
            UPDATE payments p SET order_amount = o.total_amount, order_currency = o.currency
            FROM orders o WHERE o.id = p.order_id
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE payments
                ALTER COLUMN order_amount SET NOT NULL,
                ALTER COLUMN order_currency SET NOT NULL,
                -- La devise de la commande recopiée dans le paiement est bien celle de la commande
                ADD CONSTRAINT payments_order_currency_fk FOREIGN KEY (order_id, order_currency) REFERENCES orders (id, currency),
                -- Même devise : même montant, pas de taux. Devise différente : taux obligatoire.
                ADD CONSTRAINT payments_conversion_check CHECK (
                    (currency = order_currency AND amount = order_amount AND exchange_rate_id IS NULL AND exchange_rate_scaled IS NULL)
                    OR (currency <> order_currency AND exchange_rate_id IS NOT NULL AND exchange_rate_scaled > 0)
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_conversion_check, DROP CONSTRAINT IF EXISTS payments_order_currency_fk');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exchange_rate_id');
            $table->dropColumn(['order_amount', 'order_currency', 'exchange_rate_scaled']);
        });

        Schema::dropIfExists('exchange_rates');
    }
};
