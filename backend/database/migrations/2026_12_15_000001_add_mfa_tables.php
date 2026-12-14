<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MFA par TOTP (RFC 6238) : secret chiffré (users.mfa_secret, déjà présent),
     * date d'activation, dernier pas de temps accepté (un code ne sert qu'une fois)
     * et codes de récupération stockés sous forme d'empreinte uniquement.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('mfa_confirmed_at')->nullable()->after('mfa_secret');
            $table->bigInteger('mfa_last_timestep')->nullable()->after('mfa_confirmed_at');
        });

        Schema::create('mfa_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // HMAC-SHA256 du code normalisé, clé = APP_KEY : le code en clair n'est jamais stocké
            $table->char('code_hash', 64)->unique();
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mfa_recovery_codes');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mfa_confirmed_at', 'mfa_last_timestep']);
        });
    }
};
