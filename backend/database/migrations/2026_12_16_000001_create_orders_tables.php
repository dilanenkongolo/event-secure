<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('reference', 20)->unique();
            $table->char('currency', 3);
            $table->bigInteger('total_amount');      // unités mineures, recalculé côté serveur
            $table->string('status', 20)->default('PENDING');
            $table->timestampTz('expires_at');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'currency']);      // cible de la clé étrangère des lignes
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id');
            $table->foreignId('ticket_type_id')->constrained()->restrictOnDelete();
            $table->string('attendee_name', 100);
            $table->bigInteger('unit_price');
            $table->char('currency', 3);
            $table->timestampsTz();

            // Une ligne a forcément la devise de sa commande : imposé par la base
            $table->foreign(['order_id', 'currency'])->references(['id', 'currency'])->on('orders')->cascadeOnDelete();
            $table->index('order_id');
            $table->index('ticket_type_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE orders
                ADD CONSTRAINT orders_status_check CHECK (status IN ('PENDING','PAID','EXPIRED','CANCELLED','REFUNDED')),
                ADD CONSTRAINT orders_currency_check CHECK (currency IN ('CDF','USD')),
                ADD CONSTRAINT orders_total_check CHECK (total_amount > 0),
                ADD CONSTRAINT orders_paid_at_check CHECK (status NOT IN ('PAID','REFUNDED') OR paid_at IS NOT NULL)
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE order_items
                ADD CONSTRAINT order_items_price_check CHECK (unit_price > 0),
                ADD CONSTRAINT order_items_attendee_check CHECK (length(btrim(attendee_name)) >= 2)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
