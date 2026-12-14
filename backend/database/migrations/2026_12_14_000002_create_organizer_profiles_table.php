<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizer_profiles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('company_name');
            $table->string('legal_id', 64)->nullable(); // RCCM ou identifiant national
            $table->text('phone')->nullable();          // chiffré par l'application
            $table->string('status', 16)->default('PENDING');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE organizer_profiles ADD CONSTRAINT organizer_profiles_status_check CHECK (status IN ('PENDING','APPROVED','REJECTED','SUSPENDED'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('organizer_profiles');
    }
};
