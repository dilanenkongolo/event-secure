<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\EventStatus;
use App\Enums\OrganizerStatus;
use App\Enums\Role;
use App\Models\ControllerAssignment;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\OrganizerProfile;
use App\Models\Plan;
use App\Models\PlanCharge;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Comptes et événements de démonstration. Refusé en production.
 *
 * Mot de passe commun : variable SEED_DEMO_PASSWORD (backend/.env), sinon la valeur par défaut ci-dessous.
 */
class DemoSeeder extends Seeder
{
    private const DEFAULT_PASSWORD = 'EventSecure2026!';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les données de démonstration ne doivent jamais être chargées en production.');
        }

        $password = Hash::make(env('SEED_DEMO_PASSWORD', self::DEFAULT_PASSWORD));

        $admin = $this->user('Administrateur EVENT SECURE', 'admin@event-secure.test', '+243810000001', $password, Role::Admin);
        $organizer = $this->user('Organisateur Démo', 'organisateur@event-secure.test', '+243820000002', $password, Role::Organizer);
        $pendingOrganizer = $this->user('Organisateur en attente', 'organisateur.attente@event-secure.test', '+243820000003', $password, Role::Client);
        $agent = $this->user('Agent de contrôle', 'agent@event-secure.test', '+243830000004', $password, Role::Controller);
        $this->user('Client Démo', 'client@event-secure.test', '+243840000005', $password, Role::Client);

        $profile = OrganizerProfile::query()->firstOrNew(['user_id' => $organizer->id]);
        $profile->forceFill([
            'company_name' => 'Kin Événements SARL',
            'legal_id' => 'CD/KIN/RCCM/24-B-01234',
            'phone' => '+243820000002',
            'status' => OrganizerStatus::Approved,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ])->save();

        OrganizerProfile::query()->firstOrNew(['user_id' => $pendingOrganizer->id])->forceFill([
            'company_name' => 'Lushi Live',
            'legal_id' => 'CD/LSH/RCCM/25-B-00456',
            'status' => OrganizerStatus::Pending,
        ])->save();

        $this->events($profile);
        $this->assignController($profile, $agent, $organizer);
    }

    private function user(string $name, string $email, string $phone, string $passwordHash, Role $role): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'phone' => $phone,
            'password' => $passwordHash,
            'email_verified_at' => now(),
        ])->save();
        $user->syncRoles([$role->value]);

        return $user;
    }

    private function events(OrganizerProfile $organizer): void
    {
        $venue = fn (string $name) => Venue::query()->where('name', $name)->value('id');
        $category = fn (string $slug) => EventCategory::query()->where('slug', $slug)->value('id');
        $day = fn (int $days, int $hour) => now()->addDays($days)->setTime($hour, 0)->toImmutable();

        $catalog = [
            [
                'title' => 'Festival Rumba Kinshasa 2027',
                'description' => 'Trois générations de rumba congolaise sur une même scène.',
                'venue' => 'Stade des Martyrs', 'category' => 'festival',
                'starts_at' => $day(30, 17), 'hours' => 7, 'status' => EventStatus::Published,
                'types' => [
                    ['Pelouse', 15_000_00, Currency::CDF, 5000, 10],
                    ['Tribune', 40_000_00, Currency::CDF, 2000, 6],
                    ['VIP', 100_00, Currency::USD, 300, 4],
                ],
            ],
            [
                'title' => 'Conférence Cybersécurité RDC',
                'description' => 'Paiement mobile, fraude et protection des données : retours d\'expérience.',
                'venue' => 'Salle de conférences de Gombe', 'category' => 'conference',
                'starts_at' => $day(14, 9), 'hours' => 8, 'status' => EventStatus::Published,
                // Formule Premium payée : à la une pendant 7 jours
                'plan' => Plan::PREMIUM,
                'types' => [
                    ['Standard', 25_00, Currency::USD, 400, 5],
                    ['Étudiant', 10_00, Currency::USD, 150, 1],
                ],
            ],
            [
                // Portes déjà ouvertes au moment du seed : permet d'essayer le scan tout de suite
                'title' => 'Concert test du contrôle d\'accès',
                'description' => 'Événement de démonstration ouvert au contrôle pour tester le scan des billets.',
                'venue' => 'Salle de conférences de Gombe', 'category' => 'concert',
                'starts_at' => now()->addHours(2)->startOfHour()->toImmutable(), 'hours' => 6, 'status' => EventStatus::Published,
                'types' => [
                    ['Standard', 5_000_00, Currency::CDF, 200, 10],
                ],
            ],
            [
                // Événement passé : vitrine « Événements déjà réalisés » de la page d'accueil
                'title' => 'Nuit de la Rumba 2026',
                'description' => 'Édition 2026 : plus de 3 000 spectateurs, billets nominatifs contrôlés à l\'entrée.',
                'venue' => 'Stade des Martyrs', 'category' => 'concert',
                'starts_at' => $day(-20, 18), 'hours' => 5, 'status' => EventStatus::Ended,
                'types' => [
                    ['Pelouse', 10_000_00, Currency::CDF, 3000, 10],
                ],
            ],
            [
                'title' => 'Soirée humour au Palais du Peuple',
                'description' => 'Plateau d\'humoristes kinois.',
                'venue' => 'Palais du Peuple', 'category' => 'humour',
                'starts_at' => $day(45, 19), 'hours' => 3, 'status' => EventStatus::Draft,
                'types' => [
                    ['Standard', 20_000_00, Currency::CDF, 1500, 8],
                ],
            ],
        ];

        foreach ($catalog as $data) {
            $plan = Plan::byCode($data['plan'] ?? Plan::STANDARD);
            $published = in_array($data['status'], [EventStatus::Published, EventStatus::Ended], true);

            $event = Event::query()->firstOrNew(['title' => $data['title'], 'organizer_id' => $organizer->id]);
            $event->forceFill([
                'plan_id' => $plan->id,
                'commission_bps' => $published ? $plan->commission_bps : null,
                'featured_until' => $published && $plan->featured === Plan::FEATURED_DAYS && $data['status'] === EventStatus::Published
                    ? now()->addDays($plan->featured_days)
                    : null,
                'venue_id' => $venue($data['venue']),
                'category_id' => $category($data['category']),
                'description' => $data['description'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['starts_at']->addHours($data['hours']),
                'doors_open_at' => $data['starts_at']->subHours(2),
                'status' => $data['status'],
                'published_at' => in_array($data['status'], [EventStatus::Published, EventStatus::Ended], true) ? now() : null,
            ])->save();

            foreach ($data['types'] as [$name, $price, $currency, $quantity, $maxPerOrder]) {
                $event->ticketTypes()->updateOrCreate(['name' => $name], [
                    'price' => $price,
                    'currency' => $currency,
                    'quantity_total' => $quantity,
                    'max_per_order' => $maxPerOrder,
                    'sale_ends_at' => $event->ends_at,
                ]);
            }

            if ($plan->billing === Plan::BILLING_PER_EVENT) {
                PlanCharge::query()->firstOrNew(['event_id' => $event->id])->forceFill([
                    'organizer_id' => $organizer->id,
                    'plan_id' => $plan->id,
                    'kind' => PlanCharge::KIND_PER_EVENT,
                    'amount' => $plan->fee_amount,
                    'currency' => $plan->fee_currency,
                    'status' => PlanCharge::PAID,
                    'paid_at' => now(),
                    'payment_reference' => 'DEMO',
                ])->save();
            }
        }
    }

    /** L'agent de démonstration contrôle tous les événements publiés de l'organisateur. */
    private function assignController(OrganizerProfile $organizer, User $agent, User $assignedBy): void
    {
        Event::query()
            ->where('organizer_id', $organizer->id)
            ->where('status', EventStatus::Published)
            ->get()
            ->each(fn (Event $event) => ControllerAssignment::query()
                ->firstOrNew(['event_id' => $event->id, 'user_id' => $agent->id])
                ->forceFill(['gate' => 'Porte A', 'assigned_by' => $assignedBy->id])
                ->save());
    }
}
