<?php

namespace Tests\Feature\Contact;

use App\Enums\Role;
use App\Models\ContactRequest;
use App\Notifications\NewContactRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ContactRequestTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'topic' => 'CUSTOM_CONTRACT',
            'company' => 'Kin Events SARL',
            'phone' => '+243 81 234 5678',
            'expected_tickets' => 15000,
            'message' => 'Nous organisons un festival de trois jours et souhaitons une commission dégressive.',
        ];
    }

    public function test_numero_whatsapp_expose_seulement_s_il_est_configure(): void
    {
        config(['contact.whatsapp_number' => null]);
        $this->getJson('/api/v1/contact/info')->assertOk()->assertJsonPath('data.whatsapp', null);

        config(['contact.whatsapp_number' => '+243 81 000 0000']);
        $this->getJson('/api/v1/contact/info')->assertOk()->assertJsonPath('data.whatsapp', '243810000000');

        // Format local : le 0 initial est remplacé par l'indicatif pays (wa.me l'exige)
        config(['contact.whatsapp_number' => '0971 428 243']);
        $this->getJson('/api/v1/contact/info')->assertOk()
            ->assertJsonPath('data.whatsapp', '243971428243')
            ->assertJsonPath('data.phone_display', '0971 428 243');

        // E-mail du projet : exposé seulement s'il est valide
        config(['contact.email' => 'contact@example.test']);
        $this->getJson('/api/v1/contact/info')->assertJsonPath('data.email', 'contact@example.test');
        config(['contact.email' => 'pas-une-adresse']);
        $this->getJson('/api/v1/contact/info')->assertJsonPath('data.email', null);
    }

    public function test_demande_enregistree_et_transmise_aux_administrateurs(): void
    {
        Notification::fake();
        $admin = $this->userWithRole(Role::Admin);
        $other = $this->userWithRole(Role::Client);
        $organizer = $this->approvedOrganizer();

        $this->actingAs($organizer)->postJson('/api/v1/contact-requests', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'NEW');

        $request = ContactRequest::query()->sole();
        $this->assertSame($organizer->id, $request->user_id);
        $this->assertSame('+243 81 234 5678', $request->phone);
        // Téléphone chiffré en base
        $this->assertStringNotContainsString('243', (string) DB::table('contact_requests')->value('phone'));

        Notification::assertSentTo($admin, NewContactRequest::class, function (NewContactRequest $n) use ($organizer) {
            $mail = $n->toMail($organizer);

            return str_contains(implode("\n", $mail->introLines), 'commission dégressive')
                && str_contains($mail->subject, 'Contrat sur mesure');
        });
        Notification::assertNotSentTo($other, NewContactRequest::class);
    }

    public function test_validation_et_connexion_obligatoire(): void
    {
        $this->postJson('/api/v1/contact-requests', $this->payload())->assertUnauthorized();

        $this->actingAs($this->approvedOrganizer());
        $this->postJson('/api/v1/contact-requests', $this->payload(['topic' => 'AUTRE']))->assertUnprocessable()->assertJsonValidationErrors('topic');
        $this->postJson('/api/v1/contact-requests', $this->payload(['message' => 'Trop court']))->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->postJson('/api/v1/contact-requests', $this->payload(['phone' => 'abc']))->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_limite_anti_spam(): void
    {
        Notification::fake();
        $this->actingAs($this->approvedOrganizer());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/contact-requests', $this->payload())->assertCreated();
        }
        $this->postJson('/api/v1/contact-requests', $this->payload())->assertTooManyRequests();
    }
}
