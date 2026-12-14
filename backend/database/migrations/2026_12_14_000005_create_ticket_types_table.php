<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->bigInteger('price');            // unités mineures (centimes)
            $table->char('currency', 3);
            $table->integer('quantity_total');
            $table->integer('quantity_sold')->default(0);
            $table->integer('quantity_reserved')->default(0);
            $table->integer('max_per_order')->default(10);
            $table->timestampTz('sale_starts_at')->nullable();
            $table->timestampTz('sale_ends_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        // La base refuse toute survente, même si l'application se trompe (OWASP A04).
        DB::statement(<<<'SQL'
            ALTER TABLE ticket_types
                ADD CONSTRAINT ticket_types_currency_check CHECK (currency IN ('CDF','USD')),
                ADD CONSTRAINT ticket_types_price_check CHECK (price > 0),
                ADD CONSTRAINT ticket_types_quantities_check CHECK (
                    quantity_total > 0
                    AND quantity_sold >= 0
                    AND quantity_reserved >= 0
                    AND quantity_sold + quantity_reserved <= quantity_total
                ),
                ADD CONSTRAINT ticket_types_max_per_order_check CHECK (max_per_order BETWEEN 1 AND quantity_total),
                ADD CONSTRAINT ticket_types_sale_window_check CHECK (
                    sale_starts_at IS NULL OR sale_ends_at IS NULL OR sale_ends_at > sale_starts_at
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_types');
    }
};
