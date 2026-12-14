<?php

namespace Tests\Feature\Notification;

use App\Enums\Role;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TicketType;
use App\Models\User;
use App\Notifications\EventCancelledNotice;
use App\Notifications\EventReminder;
use App\Notifications\PaymentRefunded;
use App\Notifications\SecurityAlert;
use App\Notifications\TicketsIssued;
use App\Services\Sms\SmsSender;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use BuildsOrders;

    private User $client;

    private TicketType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.default' => 'fake']);
        $this->seed(PaymentMethodSeeder::class);

        $this->client = $this->userWithRole(Role::Client, ['phone' => '+243812345678']);
        $this->type = $this->eventOnSale(['name' => 'VIP', 'price' => 2_000_00, 'quantity_total' => 20]);
    }

    private function paidOrder(int $quantity = 2): Order
    {
        $order = $this->orderFor($this->client, $this->type, $quantity);
        $uuid = $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'MPESA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->json('data.uuid');
        $transaction = Payment::query()->where('uuid', $uuid)->value('transaction_id');
        $this->postJson("/api/v1/dev/fake-gateway/{$transaction}", ['outcome' => 'accept'])->assertOk();

        return $order->refresh();
    }

    public function test_billets_emis_par_e_mail_in_app_et_sms_sans_jeton(): void
    {
        $sms = new class implements SmsSender
        {
            /** @var list<array{0: string, 1: string}> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(SmsSender::class, $sms);

        $order = $this->paidOrder();

        // SMS : lien vers l'espace client, jamais de jeton
        $this->assertCount(1, $sms->sent);
        [$phone, $message] = $sms->sent[0];
        $this->assertSame('+243812345678', $phone);
        $this->assertStringContainsString('/billets', $message);
        $this->assertStringNotContainsString('EVS1.', $message);

        // In-app
        $this->actingAs($this->client)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.kind', 'tickets_issued')
            ->assertJsonPath('data.0.url', '/billets')
            ->assertJsonPath('data.0.level', 'success');
        $this->assertStringContainsString($order->reference, $this->client->notifications()->sole()->data['body']);
    }

    public function test_lecture_des_notifications_et_isolement(): void
    {
        $this->client->notifyNow(new SecurityAlert(SecurityAlert::MFA_ENABLED), ['database']);
        $this->client->notifyNow(new SecurityAlert(SecurityAlert::PASSWORD_CHANGED), ['database']);

        $id = $this->actingAs($this->client)->getJson('/api/v1/notifications')
            ->assertJsonPath('meta.unread_count', 2)
            ->json('data.0.id');

        // Notification d'un autre compte : introuvable
        $intrus = $this->userWithRole(Role::Client);
        $this->actingAs($intrus)->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');

        $this->actingAs($this->client)->postJson("/api/v1/notifications/{$id}/read")->assertNoContent();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread_count', 1);

        $this->postJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread_count', 0);

        $this->postJson('/api/v1/notifications/pas-un-uuid/read')->assertNotFound();
    }

    public function test_rappel_la_veille_une_seule_fois_par_compte(): void
    {
        Notification::fake();
        $this->paidOrder(2);
        $this->paidOrder(1);
        $this->type->event->forceFill(['doors_open_at' => now()->addHours(23), 'starts_at' => now()->addHours(24), 'ends_at' => now()->addHours(28)])->save();

        // Événement lointain : pas de rappel
        $far = $this->eventOnSale();
        $far->event->forceFill(['doors_open_at' => null, 'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(5)->addHours(3)])->save();

        $this->artisan('notifications:event-reminders')->assertSuccessful();
        $this->artisan('notifications:event-reminders')->assertSuccessful();

        Notification::assertSentToTimes($this->client, EventReminder::class, 1);
        Notification::assertSentTo($this->client, EventReminder::class, fn (EventReminder $n) => $n->ticketCount === 3
            && $n->event->is($this->type->event));
    }

    public function test_annulation_d_evenement_prevenir_les_acheteurs(): void
    {
        Notification::fake();
        $this->paidOrder();
        $pendingBuyer = $this->userWithRole(Role::Client);
        $this->orderFor($pendingBuyer, $this->type, 1); // commande non payée : pas prévenu

        $organizer = $this->approvedOrganizer();
        $event = Event::query()->findOrFail($this->type->event_id);
        $event->forceFill(['organizer_id' => $organizer->organizerProfile->id])->save();

        $this->actingAs($organizer)->postJson("/api/v1/organizer/events/{$event->uuid}/cancel")->assertOk();

        Notification::assertSentToTimes($this->client, EventCancelledNotice::class, 1);
        Notification::assertNotSentTo($pendingBuyer, EventCancelledNotice::class);
    }

    public function test_remboursement_notifie(): void
    {
        $order = $this->paidOrder();
        Notification::fake();
        $payment = Payment::query()->where('order_id', $order->id)->sole();

        $admin = $this->enableMfa($this->userWithRole(Role::Admin));
        $this->actingAs($admin)->postJson("/api/v1/admin/payments/{$payment->uuid}/refund")->assertOk();

        Notification::assertSentTo($this->client, PaymentRefunded::class, function (PaymentRefunded $n) {
            return str_contains($n->toArray($this->client)['body'], '4 000,00 CDF');
        });
    }

    public function test_alerte_connexion_depuis_un_nouvel_appareil(): void
    {
        Notification::fake();
        $login = fn (string $ua, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeader('User-Agent', $ua)
            ->postJson('/api/v1/auth/login', ['email' => $this->client->email, 'password' => 'password'])
            ->assertOk();

        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
        $android = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

        $login($chrome, '41.243.10.5');          // premier appareil du compte : pas d'alerte
        $this->postJson('/api/v1/auth/logout');
        $login($chrome, '41.243.10.77');         // même navigateur, même réseau /24 : connu
        $this->postJson('/api/v1/auth/logout');
        Notification::assertNothingSentTo($this->client);

        $login($android, '102.68.1.20');         // nouvel appareil : alerte
        Notification::assertSentTo($this->client, SecurityAlert::class, function (SecurityAlert $n) {
            $mail = $n->toMail($this->client);

            return $n->kind === SecurityAlert::NEW_DEVICE
                && $n->context['device'] === 'Chrome sur Android'
                && $n->context['ip'] === '102.68.1.x'
                && str_contains(implode(' ', $mail->introLines), 'Chrome sur Android');
        });
    }

    public function test_changement_de_mot_de_passe(): void
    {
        Notification::fake();
        $this->actingAs($this->client);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'mauvais',
            'password' => 'NouveauMotDePasse2027',
            'password_confirmation' => 'NouveauMotDePasse2027',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'NouveauMotDePasse2027',
            'password_confirmation' => 'NouveauMotDePasse2027',
        ])->assertNoContent();

        Notification::assertSentTo($this->client, SecurityAlert::class, fn (SecurityAlert $n) => $n->kind === SecurityAlert::PASSWORD_CHANGED);

        $this->postJson('/api/v1/auth/logout');
        $this->postJson('/api/v1/auth/login', ['email' => $this->client->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => $this->client->email, 'password' => 'NouveauMotDePasse2027'])->assertOk();
    }

    public function test_alertes_mfa(): void
    {
        Notification::fake();
        $user = $this->enableMfa($this->client);

        $this->actingAs($user)->postJson('/api/v1/auth/mfa/recovery-codes', ['code' => $this->totp($user)])->assertOk();

        Notification::assertSentTo($user, SecurityAlert::class, fn (SecurityAlert $n) => $n->kind === SecurityAlert::RECOVERY_CODES_REGENERATED);
    }

    public function test_echec_definitif_journalise(): void
    {
        $order = $this->paidOrder(1);
        Log::spy();

        (new TicketsIssued($order))->failed(new RuntimeException('SMTP indisponible'));

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $message === 'notification.failed'
            && $context['notification'] === TicketsIssued::class
            && $context['error'] === 'SMTP indisponible');
    }

    public function test_notifications_en_file_avec_reprise(): void
    {
        $notification = new SecurityAlert(SecurityAlert::NEW_DEVICE);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(5, $notification->tries);
        $this->assertSame([30, 120, 600, 1800], $notification->backoff());
    }
}
