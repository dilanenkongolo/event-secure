<?php

namespace Tests\Feature\Ticket;

use App\Enums\Role;
use App\Events\PaymentSucceeded;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SigningKey;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Notifications\TicketsIssued;
use App\Services\Ticket\SigningKeyStore;
use App\Services\Ticket\TicketIssuer;
use App\Services\Ticket\TicketTokenSigner;
use App\Services\Ticket\TicketVault;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use BuildsOrders;

    private User $client;

    private TicketType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.default' => 'fake']);
        $this->seed(PaymentMethodSeeder::class);
        Notification::fake();

        $this->client = $this->userWithRole(Role::Client);
        $this->type = $this->eventOnSale(['name' => 'VIP', 'quantity_total' => 10]);
    }

    /** Commande payée via le simulateur : notification signée, vérification, puis émission. */
    private function paidOrder(int $quantity = 2): Order
    {
        $order = $this->orderFor($this->client, $this->type, $quantity);
        $uuid = $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'MPESA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->json('data.uuid');
        $transaction = Payment::query()->where('uuid', $uuid)->value('transaction_id');

        $this->postJson("/api/v1/dev/fake-gateway/{$transaction}", ['outcome' => 'accept'])->assertOk();

        return $order->refresh();
    }

    private function token(Ticket $ticket): string
    {
        return app(TicketVault::class)->token($ticket);
    }

    public function test_paiement_confirme_emet_un_billet_nominatif_par_place(): void
    {
        $order = $this->paidOrder(2);

        $tickets = Ticket::query()->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertCount(2, $tickets);
        $this->assertSame(['Participant A', 'Participant B'], $tickets->pluck('attendee_name')->all());
        $this->assertSame(['VALID', 'VALID'], $tickets->pluck('status.value')->all());
        $this->assertMatchesRegularExpression('/^EVS-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $tickets[0]->reference);
        $this->assertNotSame($tickets[0]->token_hash, $tickets[1]->token_hash);

        Notification::assertSentToTimes($this->client, TicketsIssued::class, 1);
    }

    public function test_e_mail_avec_le_pdf_en_piece_jointe_et_sans_jeton(): void
    {
        $order = $this->paidOrder(2);

        Notification::assertSentTo($this->client, TicketsIssued::class, function (TicketsIssued $notification) use ($order) {
            $mail = $notification->toMail($this->client);
            $pdf = $mail->rawAttachments[0]['data'] ?? '';
            $body = implode(' ', [...$mail->introLines, ...$mail->outroLines, $mail->actionUrl]);

            return count($mail->rawAttachments) === 1
                && str_starts_with($pdf, '%PDF')
                && str_contains($mail->subject, $this->type->event->title)
                && str_contains($body, $order->reference)
                && ! str_contains($body, TicketTokenSigner::PREFIX.'.');
        });
    }

    public function test_emission_idempotente(): void
    {
        $order = $this->paidOrder(2);

        [$again, $issued] = app(TicketIssuer::class)->issueFor($order);
        $this->assertFalse($issued);
        $this->assertCount(2, $again);

        // Rejeu de l'événement (listener relancé par la file) : aucun second lot
        PaymentSucceeded::dispatch(Payment::query()->where('order_id', $order->id)->sole());
        $this->assertSame(2, Ticket::query()->where('order_id', $order->id)->count());
        Notification::assertSentToTimes($this->client, TicketsIssued::class, 1);
    }

    public function test_commande_non_payee_ne_recoit_pas_de_billets(): void
    {
        $order = $this->orderFor($this->client, $this->type, 1);

        [$tickets, $issued] = app(TicketIssuer::class)->issueFor($order);

        $this->assertFalse($issued);
        $this->assertCount(0, $tickets);
    }

    public function test_jeton_signe_et_verifiable(): void
    {
        $ticket = Ticket::query()->where('order_id', $this->paidOrder(1)->id)->sole();
        $token = $this->token($ticket);

        $this->assertStringStartsWith('EVS1.', $token);
        // Aucune donnée personnelle dans le jeton
        $this->assertStringNotContainsString('Participant', base64_decode(strtr(explode('.', $token)[1], '-_', '+/')));

        $claims = app(TicketTokenSigner::class)->verify($token);
        $this->assertNotNull($claims);
        $this->assertSame($ticket->uuid, $claims['tid']);
        $this->assertSame($this->type->event->uuid, $claims['eid']);
        $this->assertSame($ticket->token_hash, $claims['nonce_hash']);
        $this->assertSame($ticket->signing_kid, $claims['kid']);
    }

    public function test_jeton_altere_ou_fabrique_refuse(): void
    {
        $ticket = Ticket::query()->where('order_id', $this->paidOrder(1)->id)->sole();
        $signer = app(TicketTokenSigner::class);
        [$prefix, $payload, $signature] = explode('.', $this->token($ticket));

        $json = json_decode(sodium_base642bin($payload, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), true);
        $forged = sodium_bin2base64(json_encode([...$json, 'tid' => (string) Str::uuid()]), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        // Contenu modifié (autre billet), signature conservée
        $this->assertNull($signer->verify("{$prefix}.{$forged}.{$signature}"));
        // Signature d'une autre clé, inconnue de la base
        $other = sodium_crypto_sign_keypair();
        $alien = sodium_bin2base64(sodium_crypto_sign_detached("{$prefix}.{$payload}", sodium_crypto_sign_secretkey($other)), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $this->assertNull($signer->verify("{$prefix}.{$payload}.{$alien}"));
        // Formats invalides
        foreach (['', 'EVS1', "EVS2.{$payload}.{$signature}", "{$prefix}.{$payload}", "{$prefix}.!!.{$signature}", str_repeat('A', 2000)] as $bad) {
            $this->assertNull($signer->verify($bad), $bad);
        }
    }

    public function test_rotation_et_revocation_des_cles(): void
    {
        $first = Ticket::query()->where('order_id', $this->paidOrder(1)->id)->sole();
        $keys = app(SigningKeyStore::class);
        $signer = app(TicketTokenSigner::class);

        // La clé privée n'est pas en base : seule la clé publique (32 octets) y figure
        $row = SigningKey::query()->where('kid', $first->signing_kid)->sole();
        $this->assertSame(32, strlen(base64_decode($row->public_key)));
        $file = config('tickets.keys_path').'/'.$first->signing_kid.'.key';
        $this->assertFileExists($file);
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame(0600, fileperms($file) & 0777);
        }

        // Rotation : les anciens billets restent valides, les nouveaux portent le nouveau kid
        $new = $keys->generate();
        $this->assertNotNull($signer->verify($this->token($first)));
        $second = Ticket::query()->where('order_id', $this->paidOrder(1)->id)->sole();
        $this->assertSame($new->kid, $second->signing_kid);

        // Révocation : tous les billets de la clé compromise sont refusés
        $keys->revoke($first->signing_kid);
        $this->assertNull($signer->verify($this->token($first)));
        $this->assertNotNull($signer->verify($this->token($second)));
    }

    public function test_liste_et_detail_sans_jeton_ni_billets_d_autrui(): void
    {
        $order = $this->paidOrder(2);
        $ticket = Ticket::query()->where('order_id', $order->id)->orderBy('id')->first();

        $list = $this->actingAs($this->client)->getJson('/api/v1/tickets')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.category', 'VIP')
            ->assertJsonPath('data.0.order_reference', $order->reference);
        $this->assertStringNotContainsString('EVS1.', $list->getContent());
        $this->assertStringNotContainsString($ticket->token_hash, $list->getContent());

        $this->getJson("/api/v1/tickets/{$ticket->uuid}")->assertOk()->assertJsonPath('data.attendee_name', 'Participant A');

        $intrus = $this->userWithRole(Role::Client);
        $this->actingAs($intrus)->getJson('/api/v1/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($intrus)->getJson("/api/v1/tickets/{$ticket->uuid}")->assertNotFound();
        $this->actingAs($intrus)->getJson("/api/v1/tickets/{$ticket->uuid}/qr")->assertNotFound();
        $this->actingAs($intrus)->getJson("/api/v1/tickets/{$ticket->uuid}/download")->assertNotFound();
    }

    public function test_qr_code_du_billet(): void
    {
        $ticket = Ticket::query()->where('order_id', $this->paidOrder(1)->id)->sole();

        $response = $this->actingAs($this->client)->get("/api/v1/tickets/{$ticket->uuid}/qr")->assertOk();

        $this->assertStringStartsWith('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('<svg', $response->getContent());
    }

    public function test_telechargement_par_url_signee_temporaire(): void
    {
        [$ticket, $other] = Ticket::query()->where('order_id', $this->paidOrder(2)->id)->orderBy('id')->get()->all();

        $url = $this->actingAs($this->client)->getJson("/api/v1/tickets/{$ticket->uuid}/download")
            ->assertOk()
            ->json('data.url');
        $this->assertStringStartsWith("/api/v1/tickets/{$ticket->uuid}/pdf?expires=", $url);

        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Signature modifiée, ou lien d'un autre billet : refusé
        $this->get(substr($url, 0, -4).'0000')->assertForbidden();
        $this->get(str_replace($ticket->uuid, $other->uuid, $url))->assertForbidden();

        // Lien expiré
        $this->travel(6)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_remboursement_annule_les_billets(): void
    {
        $order = $this->paidOrder(2);
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $ticket = Ticket::query()->where('order_id', $order->id)->orderBy('id')->first();

        $admin = $this->enableMfa($this->userWithRole(Role::Admin));
        $this->actingAs($admin)->postJson("/api/v1/admin/payments/{$payment->uuid}/refund")->assertOk();

        $this->assertSame(2, Ticket::query()->where('order_id', $order->id)->where('status', 'CANCELLED')->count());
        $this->actingAs($this->client)->getJson("/api/v1/tickets/{$ticket->uuid}/qr")->assertStatus(410);
        $this->getJson('/api/v1/tickets')->assertJsonCount(0, 'data');
    }

    public function test_reemission_par_l_administrateur(): void
    {
        $ticket = Ticket::query()->where('order_id', $this->paidOrder(1)->id)->sole();
        $oldToken = $this->token($ticket);
        $url = "/api/v1/admin/tickets/{$ticket->uuid}/reissue";
        $body = ['attendee_name' => 'Grâce Mbuyi', 'reason' => 'Erreur de saisie du client'];

        $this->actingAs($this->client)->postJson($url, $body)->assertForbidden();

        $admin = $this->enableMfa($this->userWithRole(Role::Admin));
        $newUuid = $this->actingAs($admin)->postJson($url, $body)
            ->assertCreated()
            ->assertJsonPath('data.attendee_name', 'Grâce Mbuyi')
            ->assertJsonPath('data.status', 'VALID')
            ->json('data.uuid');

        $ticket->refresh();
        $new = Ticket::query()->where('uuid', $newUuid)->sole();
        $this->assertSame('CANCELLED', $ticket->status->value);
        $this->assertSame($new->id, $ticket->replaced_by_id);
        $this->assertNotSame($ticket->token_hash, $new->token_hash);

        // L'ancien jeton reste cryptographiquement valide, mais son billet est annulé : le contrôle (M8) le refusera
        $this->assertSame($ticket->token_hash, app(TicketTokenSigner::class)->verify($oldToken)['nonce_hash']);

        // Un billet annulé ne se réémet pas
        $this->actingAs($admin)->postJson($url, $body)->assertConflict();
    }

    public function test_commande_payee_sans_billets_rattrapee(): void
    {
        Event::fake([PaymentSucceeded::class]);
        $order = $this->paidOrder(2);
        $this->assertSame('PAID', $order->status->value);
        $this->assertSame(0, Ticket::query()->count());

        $this->travel(3)->minutes();
        $this->artisan('tickets:issue-missing')->assertSuccessful();

        $this->assertSame(2, Ticket::query()->where('order_id', $order->id)->count());
        Notification::assertSentToTimes($this->client, TicketsIssued::class, 1);
    }

    public function test_sans_cle_active_en_production_l_emission_echoue(): void
    {
        config(['tickets.auto_generate_key' => false]);

        $this->expectException(\RuntimeException::class);
        app(TicketTokenSigner::class)->issue((string) Str::uuid(), (string) Str::uuid());
    }
}
