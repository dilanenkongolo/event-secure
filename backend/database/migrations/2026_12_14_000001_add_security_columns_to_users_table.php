<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Colonnes du module M1 : identifiant public, téléphone chiffré, statut, MFA.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            // Chiffré par l'application (cast « encrypted ») : jamais en clair en base
            $table->text('phone')->nullable()->after('email');
            $table->string('status', 16)->default('ACTIVE')->after('password');
            $table->boolean('mfa_enabled')->default(false)->after('status');
            $table->text('mfa_secret')->nullable()->after('mfa_enabled');
            $table->timestampTz('last_login_at')->nullable()->after('mfa_secret');
        });

        DB::statement('UPDATE users SET uuid = gen_random_uuid() WHERE uuid IS NULL');
        DB::statement('ALTER TABLE users ALTER COLUMN uuid SET NOT NULL');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('ACTIVE','SUSPENDED'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['uuid', 'phone', 'status', 'mfa_enabled', 'mfa_secret', 'last_login_at']);
        });
    }
};
