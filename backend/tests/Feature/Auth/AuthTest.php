<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private const PASSWORD = 'Kinshasa-2026-Secure';

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Grâce Mbuyi',
            'email' => 'grace@example.cd',
            'phone' => '0812345678',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    public function test_un_visiteur_peut_creer_un_compte_client(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload());

        $response->assertCreated()
            ->assertJsonPath('data.email', 'grace@example.cd')
            ->assertJsonPath('data.roles', ['client'])
            ->assertJsonMissingPath('data.id')
            ->assertJsonMissingPath('data.password');

        $user = User::where('email', 'grace@example.cd')->firstOrFail();
        $this->assertSame('+243812345678', $user->phone);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertAuthenticatedAs($user, 'web');

        // Téléphone chiffré en base : jamais en clair
        $raw = DB::table('users')->where('id', $user->id)->value('phone');
        $this->assertStringNotContainsString('812345678', $raw);
    }

    public function test_l_inscription_refuse_un_mot_de_passe_faible(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload([
            'password' => 'court',
            'password_confirmation' => 'court',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_l_inscription_refuse_un_email_deja_utilise_et_un_numero_invalide(): void
    {
        User::factory()->create(['email' => 'grace@example.cd']);

        $this->postJson('/api/v1/auth/register', $this->registerPayload([
            'email' => 'GRACE@example.cd',
            'phone' => '+33612345678',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone']);
    }

    public function test_l_inscription_ignore_un_role_envoye_par_le_client(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload(['role' => 'admin', 'roles' => ['admin']]))
            ->assertCreated()
            ->assertJsonPath('data.roles', ['client']);
    }

    public function test_connexion_puis_me_puis_deconnexion(): void
    {
        $user = $this->userWithRole(Role::Client, ['email' => 'client@example.cd', 'password' => self::PASSWORD]);

        $this->postJson('/api/v1/auth/login', ['email' => 'CLIENT@example.cd', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.uuid', $user->uuid);

        $this->assertNotNull($user->refresh()->last_login_at);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'client@example.cd');

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_un_mauvais_mot_de_passe_renvoie_un_message_generique(): void
    {
        $this->userWithRole(Role::Client, ['email' => 'client@example.cd', 'password' => self::PASSWORD]);

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => 'client@example.cd', 'password' => 'mauvais']);
        $unknownEmail = $this->postJson('/api/v1/auth/login', ['email' => 'inconnu@example.cd', 'password' => 'mauvais']);

        $wrongPassword->assertUnprocessable();
        $unknownEmail->assertUnprocessable();
        // Même réponse : pas d'énumération des comptes
        $this->assertSame($wrongPassword->json('errors.email'), $unknownEmail->json('errors.email'));
    }

    public function test_cinq_echecs_bloquent_le_couple_email_ip(): void
    {
        $this->userWithRole(Role::Client, ['email' => 'client@example.cd', 'password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'client@example.cd', 'password' => 'mauvais'])
                ->assertUnprocessable();
        }

        // Même le bon mot de passe est refusé pendant le blocage
        $this->postJson('/api/v1/auth/login', ['email' => 'client@example.cd', 'password' => self::PASSWORD])
            ->assertStatus(429);
        $this->assertGuest('web');
    }

    public function test_un_compte_suspendu_ne_peut_pas_se_connecter(): void
    {
        $user = $this->userWithRole(Role::Client, ['email' => 'client@example.cd', 'password' => self::PASSWORD]);
        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $this->postJson('/api/v1/auth/login', ['email' => 'client@example.cd', 'password' => self::PASSWORD])
            ->assertUnprocessable();
        $this->assertGuest('web');
    }

    public function test_me_sans_session_renvoie_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
