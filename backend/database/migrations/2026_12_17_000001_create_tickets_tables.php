<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clés publiques de signature des billets. La clé privée n'est jamais en base.
        Schema::create('signing_keys', function (Blueprint $table) {
            $table->id();
            $table->string('kid', 32)->unique();
            $table->string('algorithm', 16)->default('Ed25519');
            $table->string('public_key', 64);        // base64 de la clé publique (32 octets)
            $table->string('status', 10)->default('ACTIVE');
            $table->timestampTz('activated_at');
            $table->timestampTz('retired_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE signing_keys
                ADD CONSTRAINT signing_keys_status_check CHECK (status IN ('ACTIVE','RETIRED','REVOKED')),
                ADD CONSTRAINT signing_keys_algorithm_check CHECK (algorithm = 'Ed25519')
            SQL);

        // Une seule clé active à la fois
        DB::statement("CREATE UNIQUE INDEX signing_keys_one_active ON signing_keys (status) WHERE status = 'ACTIVE'");

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 20)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('attendee_name', 100);
            $table->char('token_hash', 64)->unique();   // SHA-256 du nonce : le QR ne peut pas être recréé depuis la base
            $table->string('signing_kid', 32);
            $table->string('status', 10)->default('VALID');
            $table->timestampTz('issued_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign('signing_kid')->references('kid')->on('signing_keys')->restrictOnDelete();
            $table->index(['order_id', 'status']);
            $table->index(['event_id', 'status']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE tickets
                ADD CONSTRAINT tickets_status_check CHECK (status IN ('VALID','USED','CANCELLED')),
                ADD CONSTRAINT tickets_used_at_check CHECK (status <> 'USED' OR used_at IS NOT NULL)
            SQL);

        // Une place = un seul billet en circulation (l'émission est idempotente, la réémission annule l'ancien)
        DB::statement("CREATE UNIQUE INDEX tickets_one_live_per_item ON tickets (order_item_id) WHERE status <> 'CANCELLED'");
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('signing_keys');
    }
};
