<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Services\Auth\MfaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class MfaTest extends TestCase
{
    private const PASSWORD = 'Kinshasa-2026-Secure';

    private function login(string $email): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
    }

    private function mfaUser(Role $role = Role::Client): User
    {
        return $this->enableMfa($this->userWithRole($role, ['email' => 'mfa@example.cd', 'password' => self::PASSWORD]));
    }

    // ---------- Enrôlement ----------

    public function test_enrolement_complet_avec_codes_de_recuperation(): void
    {
        $user = $this->userWithRole(Role::Client, ['password' => self::PASSWORD]);
        $this->actingAs($user);

        $this->postJson('/api/v1/auth/mfa/setup', ['password' => 'mauvais'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $setup = $this->postJson('/api/v1/auth/mfa/setup', ['password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonStructure(['data' => ['secret', 'otpauth_uri', 'qr_svg']]);

        $this->assertStringStartsWith('otpauth://totp/', $setup->json('data.otpauth_uri'));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $setup->json('data.qr_svg'));
        $this->assertFalse($user->refresh()->mfa_enabled, "La MFA n'est pas active avant confirmation");

        // Secret chiffré en base
        $raw = DB::table('users')->where('id', $user->id)->value('mfa_secret');
        $this->assertStringNotContainsString($setup->json('data.secret'), $raw);

        $this->postJson('/api/v1/auth/mfa/confirm', ['code' => '000000'])->assertUnprocessable();

        $codes = $this->postJson('/api/v1/auth/mfa/confirm', ['code' => $this->totp($user->refresh())])
            ->assertOk()
            ->json('data.recovery_codes');

        $this->assertCount(8, $codes);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $codes[0]);
        $this->assertTrue($user->refresh()->mfa_enabled);

        // Seules les empreintes sont stockées
        $this->assertDatabaseMissing('mfa_recovery_codes', ['code_hash' => $codes[0]]);
        $this->assertSame(8, DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count());
    }

    public function test_setup_refuse_si_deja_active(): void
    {
        $this->actingAs($this->mfaUser())
            ->postJson('/api/v1/auth/mfa/setup', ['password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mfa');
    }

    // ---------- Connexion ----------

    public function test_le_mot_de_passe_seul_n_ouvre_pas_la_session(): void
    {
        $this->mfaUser();

        $this->login('mfa@example.cd')
            ->assertOk()
            ->assertExactJson(['mfa_required' => true]);

        $this->assertGuest('web');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_connexion_avec_code_totp(): void
    {
        $user = $this->mfaUser();
        $this->login('mfa@example.cd');

        $this->postJson('/api/v1/auth/mfa/verify', ['code' => $this->totp($user)])
            ->assertOk()
            ->assertJsonPath('data.uuid', $user->uuid);

        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_un_code_totp_ne_sert_qu_une_fois(): void
    {
        $user = $this->mfaUser();
        $code = $this->totp($user);

        $this->login('mfa@example.cd');
        $this->postJson('/api/v1/auth/mfa/verify', ['code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/logout')->assertNoContent();

        // Code intercepté et rejoué dans la même fenêtre de 30 s
        $this->login('mfa@example.cd');
        $this->postJson('/api/v1/auth/mfa/verify', ['code' => $code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->assertGuest('web');
    }

    public function test_un_code_de_la_fenetre_suivante_ne_sert_qu_une_fois(): void
    {
        $user = $this->mfaUser();
        $mfa = app(MfaService::class);
        $google2fa = app(Google2FA::class);

        // Code du pas suivant (+30 s), accepté grâce à la tolérance d'horloge
        $nextCode = $google2fa->oathTotp($user->mfa_secret, $google2fa->getTimestamp() + 1);

        $this->assertTrue($mfa->verifyTotp($user, $nextCode));
        $this->assertFalse($mfa->verifyTotp($user->refresh(), $nextCode), 'Le même code ne doit pas être accepté deux fois');
        // Le code courant, plus ancien que le dernier accepté, est refusé lui aussi
        $this->assertFalse($mfa->verifyTotp($user->refresh(), $this->totp($user)));
    }

    public function test_code_de_recuperation_a_usage_unique(): void
    {
        $user = $this->mfaUser();
        $this->actingAs($user);
        $codes = $this->postJson('/api/v1/auth/mfa/recovery-codes', ['code' => $this->totp($user)])
            ->assertOk()->json('data.recovery_codes');
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->login('mfa@example.cd');
        // Saisie tolérante : minuscules, sans tirets
        $this->postJson('/api/v1/auth/mfa/verify', ['recovery_code' => strtolower(str_replace('-', '', $codes[0]))])
            ->assertOk()
            ->assertJsonPath('meta.recovery_codes_remaining', 7);
        $this->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->login('mfa@example.cd');
        $this->postJson('/api/v1/auth/mfa/verify', ['recovery_code' => $codes[0]])->assertUnprocessable();
    }

    public function test_verify_sans_connexion_en_attente(): void
    {
        $this->postJson('/api/v1/auth/mfa/verify', ['code' => '123456'])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'mfa_challenge_expired');
    }

    public function test_la_connexion_en_attente_expire_apres_5_minutes(): void
    {
        $user = $this->mfaUser();
        $this->login('mfa@example.cd');

        $this->travel(6)->minutes();

        $this->postJson('/api/v1/auth/mfa/verify', ['code' => $this->totp($user)])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'mfa_challenge_expired');
    }

    public function test_cinq_codes_faux_annulent_la_connexion_en_attente(): void
    {
        $user = $this->mfaUser();
        $this->login('mfa@example.cd');

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/mfa/verify', ['code' => '000000'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(429);

        // Même le bon code ne suffit plus : il faut ressaisir le mot de passe
        $this->postJson('/api/v1/auth/mfa/verify', ['code' => $this->totp($user)])->assertUnauthorized();
        $this->assertGuest('web');
    }

    // ---------- Obligation selon le rôle ----------

    public function test_un_organisateur_sans_mfa_est_bloque_dans_son_espace(): void
    {
        $user = $this->userWithRole(Role::Organizer);
        OrganizerProfile::factory()->for($user)->create();

        $this->actingAs($user)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonPath('data.mfa_enabled', false);

        $this->getJson('/api/v1/organizer/events')
            ->assertForbidden()
            ->assertJsonPath('code', 'mfa_setup_required');
    }

    public function test_un_client_n_est_pas_oblige(): void
    {
        $this->actingAs($this->userWithRole(Role::Client))
            ->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.mfa_required', false);
    }

    public function test_un_organisateur_ne_peut_pas_desactiver_la_mfa(): void
    {
        $user = $this->approvedOrganizer();
        $user->forceFill(['password' => self::PASSWORD])->save();

        $this->actingAs($user)
            ->deleteJson('/api/v1/auth/mfa', ['password' => self::PASSWORD, 'code' => $this->totp($user)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mfa');

        $this->assertTrue($user->refresh()->mfa_enabled);
    }

    public function test_un_client_peut_desactiver_avec_mot_de_passe_et_code(): void
    {
        $user = $this->mfaUser();
        $this->actingAs($user);

        $this->deleteJson('/api/v1/auth/mfa', ['password' => self::PASSWORD, 'code' => '000000'])
            ->assertUnprocessable();

        $this->deleteJson('/api/v1/auth/mfa', ['password' => self::PASSWORD, 'code' => $this->totp($user)])
            ->assertNoContent();

        $user->refresh();
        $this->assertFalse($user->mfa_enabled);
        $this->assertNull($user->mfa_secret);
        $this->assertSame(0, DB::table('mfa_recovery_codes')->where('user_id', $user->id)->count());
    }
}
