<?php

namespace Tests;

use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Services\Auth\MfaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Rôles présents dans chaque test. */
    protected bool $seed = true;

    protected string $seeder = RoleSeeder::class;

    /**
     * Garde-fou exécuté avant que RefreshDatabase ne vide la base :
     * les tests ne doivent jamais toucher la base de développement.
     */
    protected function beforeRefreshingDatabase(): void
    {
        if (DB::connection()->getDatabaseName() !== 'event_test') {
            throw new RuntimeException('Les tests doivent tourner sur la base event_test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Billets : jetons et PDF sur un disque factice, clés de signature dans un répertoire temporaire
        Storage::fake('local');
        config(['tickets.keys_path' => sys_get_temp_dir().'/event-secure-test-keys/'.getmypid()]);

        // Requêtes « venant du frontend » : Sanctum active alors la session (mode SPA)
        $this->withHeaders([
            'Origin' => 'http://localhost',
            'Referer' => 'http://localhost/',
            'Accept' => 'application/json',
        ]);
    }

    protected function userWithRole(Role $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role->value);

        return $user;
    }

    /** Organisateur validé, MFA active (obligatoire pour accéder à l'espace organisateur). */
    protected function approvedOrganizer(): User
    {
        $user = $this->userWithRole(Role::Organizer);
        OrganizerProfile::factory()->for($user)->create();

        return $this->enableMfa($user);
    }

    /** Active la MFA directement en base, sans consommer de code (le code courant reste utilisable). */
    protected function enableMfa(User $user): User
    {
        $user->forceFill([
            'mfa_secret' => app(Google2FA::class)->generateSecretKey(32),
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now(),
        ])->save();

        return $user->refresh();
    }

    protected function totp(User $user): string
    {
        return app(MfaService::class)->currentCode($user->mfa_secret);
    }
}
