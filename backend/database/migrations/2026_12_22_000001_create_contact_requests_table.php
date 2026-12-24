<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes de contrat sur mesure et demandes spéciales des organisateurs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('topic', 30);             // CUSTOM_CONTRACT | HIGH_VOLUME | SPONSORSHIP | OTHER
            $table->string('company', 150)->nullable();
            $table->text('phone')->nullable();       // chiffré par l'application
            $table->integer('expected_tickets')->nullable();
            $table->text('message');
            $table->string('status', 20)->default('NEW');
            $table->string('ip', 45)->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE contact_requests
                ADD CONSTRAINT contact_requests_topic_check CHECK (topic IN ('CUSTOM_CONTRACT','HIGH_VOLUME','SPONSORSHIP','OTHER')),
                ADD CONSTRAINT contact_requests_status_check CHECK (status IN ('NEW','HANDLED')),
                ADD CONSTRAINT contact_requests_tickets_check CHECK (expected_tickets IS NULL OR expected_tickets > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_requests');
    }
};
