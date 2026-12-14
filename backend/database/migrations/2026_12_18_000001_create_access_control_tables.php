<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Affectation des agents de contrôle aux événements (et à une porte par défaut)
        Schema::create('event_controllers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('gate', 50)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['event_id', 'user_id']);
            $table->index('user_id');
        });

        // Journal de toutes les tentatives de scan, acceptées ou non
        Schema::create('ticket_scans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('controller_id')->constrained('users')->restrictOnDelete();
            $table->string('gate', 50);
            $table->string('result', 20);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestampTz('scanned_at');

            $table->index(['event_id', 'scanned_at']);
            $table->index(['controller_id', 'scanned_at']);
            $table->index(['ticket_id', 'result']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ticket_scans
                ADD CONSTRAINT ticket_scans_result_check
                CHECK (result IN ('ACCEPTED','ALREADY_USED','INVALID','WRONG_EVENT','CANCELLED','NOT_ASSIGNED'))
            SQL);

        // Dernier rempart : un billet ne peut être accepté qu'une seule fois, même si l'application se trompe
        DB::statement("CREATE UNIQUE INDEX ticket_scans_one_accepted ON ticket_scans (ticket_id) WHERE result = 'ACCEPTED'");
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_scans');
        Schema::dropIfExists('event_controllers');
    }
};
