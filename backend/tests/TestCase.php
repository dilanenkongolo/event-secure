<?php

namespace Tests;

use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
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

    protected function approvedOrganizer(): User
    {
        $user = $this->userWithRole(Role::Organizer);
        OrganizerProfile::factory()->for($user)->create();

        return $user->refresh();
    }
}
