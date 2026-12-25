<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formules organisateur (M12) : offres modifiables par l'administrateur, frais dus
 * (Premium par événement, abonnement mensuel) et partage de chaque paiement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();          // structure fixe, jamais modifiée
            $table->string('name', 60);
            $table->string('tagline', 160)->nullable();
            $table->integer('commission_bps');             // points de base : 500 = 5 %
            $table->bigInteger('fee_amount')->default(0);  // unités mineures
            $table->char('fee_currency', 3)->default('USD');
            $table->string('billing', 12);                 // NONE | PER_EVENT | MONTHLY
            $table->string('featured', 8)->default('NONE'); // NONE | DAYS | SALE (toute la vente)
            $table->smallInteger('featured_days')->nullable();
            $table->integer('max_events')->nullable();     // null : illimité
            $table->integer('max_tickets_per_event')->nullable();
            $table->boolean('mobile_money_only')->default(false);
            $table->jsonb('features');                     // avantages affichés
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE plans
                ADD CONSTRAINT plans_code_check CHECK (code IN ('DISCOVERY','STANDARD','PREMIUM','SUBSCRIPTION')),
                ADD CONSTRAINT plans_commission_check CHECK (commission_bps BETWEEN 0 AND 5000),
                ADD CONSTRAINT plans_currency_check CHECK (fee_currency IN ('CDF','USD')),
                ADD CONSTRAINT plans_billing_check CHECK (billing IN ('NONE','PER_EVENT','MONTHLY')),
                ADD CONSTRAINT plans_fee_check CHECK ((billing = 'NONE' AND fee_amount = 0) OR (billing <> 'NONE' AND fee_amount > 0)),
                ADD CONSTRAINT plans_featured_check CHECK (
                    (featured = 'DAYS' AND featured_days BETWEEN 1 AND 365)
                    OR (featured IN ('NONE','SALE') AND featured_days IS NULL)),
                ADD CONSTRAINT plans_limits_check CHECK (
                    (max_events IS NULL OR max_events > 0) AND (max_tickets_per_event IS NULL OR max_tickets_per_event > 0)),
                ADD CONSTRAINT plans_features_check CHECK (jsonb_typeof(features) = 'array')
            SQL);

        // Offres de départ : données de référence, nécessaires aux événements existants
        $now = now();
        DB::table('plans')->insert([
            [
                'code' => 'DISCOVERY', 'name' => 'Découverte', 'tagline' => 'Pour tester la plateforme',
                'commission_bps' => 0, 'fee_amount' => 0, 'billing' => 'NONE', 'featured' => 'NONE', 'featured_days' => null,
                'max_events' => 1, 'max_tickets_per_event' => 50, 'mobile_money_only' => true, 'sort_order' => 1,
                'features' => json_encode(['1 seul événement au total', '50 billets maximum', 'Paiement Mobile Money']),
            ],
            [
                'code' => 'STANDARD', 'name' => 'Standard', 'tagline' => 'Aucun frais fixe',
                'commission_bps' => 800, 'fee_amount' => 0, 'billing' => 'NONE', 'featured' => 'NONE', 'featured_days' => null,
                'max_events' => null, 'max_tickets_per_event' => null, 'mobile_money_only' => false, 'sort_order' => 2,
                'features' => json_encode(['Événements illimités', 'Tous les moyens de paiement', 'Aucun frais fixe']),
            ],
            [
                'code' => 'PREMIUM', 'name' => 'Premium', 'tagline' => 'Pour un grand événement',
                'commission_bps' => 500, 'fee_amount' => 5000, 'billing' => 'PER_EVENT', 'featured' => 'DAYS', 'featured_days' => 7,
                'max_events' => null, 'max_tickets_per_event' => null, 'mobile_money_only' => false, 'sort_order' => 3,
                'features' => json_encode(['Événement à la une pendant 7 jours', 'Commission réduite à 5 %', 'Tous les moyens de paiement']),
            ],
            [
                'code' => 'SUBSCRIPTION', 'name' => 'Abonnement', 'tagline' => 'Pour les organisateurs réguliers',
                'commission_bps' => 500, 'fee_amount' => 20000, 'billing' => 'MONTHLY', 'featured' => 'SALE', 'featured_days' => null,
                'max_events' => null, 'max_tickets_per_event' => null, 'mobile_money_only' => false, 'sort_order' => 4,
                'features' => json_encode(['Événements illimités', 'À la une pendant toute la vente', 'Commission réduite à 5 %']),
            ],
        ]);
        DB::table('plans')->update(['fee_currency' => 'USD', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->integer('commission_bps')->nullable();     // figée à la publication
            $table->timestampTz('featured_until')->nullable(); // « à la une » jusqu'à cette date
            $table->index('featured_until');
        });

        DB::table('events')->update(['plan_id' => DB::table('plans')->where('code', 'STANDARD')->value('id')]);
        DB::statement('ALTER TABLE events ALTER COLUMN plan_id SET NOT NULL');
        DB::statement('ALTER TABLE events ADD CONSTRAINT events_commission_check CHECK (commission_bps IS NULL OR commission_bps BETWEEN 0 AND 5000)');

        // Frais dus par l'organisateur : Premium (par événement) ou abonnement (par mois)
        Schema::create('plan_charges', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organizer_id')->constrained('organizer_profiles')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 12);                    // PER_EVENT | MONTHLY
            $table->bigInteger('amount');                  // figé à la création
            $table->char('currency', 3);
            $table->string('status', 12)->default('PENDING');
            $table->timestampTz('period_starts_at')->nullable();
            $table->timestampTz('period_ends_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->foreignId('marked_paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['organizer_id', 'kind', 'status']);
            $table->index(['status', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE plan_charges
                ADD CONSTRAINT plan_charges_kind_check CHECK (
                    (kind = 'PER_EVENT' AND event_id IS NOT NULL) OR (kind = 'MONTHLY' AND event_id IS NULL)),
                ADD CONSTRAINT plan_charges_status_check CHECK (status IN ('PENDING','PAID','CANCELLED')),
                ADD CONSTRAINT plan_charges_amount_check CHECK (amount > 0),
                ADD CONSTRAINT plan_charges_currency_check CHECK (currency IN ('CDF','USD')),
                ADD CONSTRAINT plan_charges_paid_check CHECK (status <> 'PAID' OR paid_at IS NOT NULL),
                ADD CONSTRAINT plan_charges_period_check CHECK (
                    kind <> 'MONTHLY' OR status <> 'PAID'
                    OR (period_starts_at IS NOT NULL AND period_ends_at > period_starts_at))
            SQL);

        // Un seul frais Premium actif par événement, une seule demande d'abonnement en attente par organisateur
        DB::statement("CREATE UNIQUE INDEX plan_charges_one_per_event ON plan_charges (event_id) WHERE status <> 'CANCELLED'");
        DB::statement("CREATE UNIQUE INDEX plan_charges_one_pending_month ON plan_charges (organizer_id) WHERE kind = 'MONTHLY' AND status = 'PENDING'");

        // Partage de chaque paiement encaissé : commission EVENT SECURE et part organisateur
        Schema::create('payment_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->foreignId('organizer_id')->constrained('organizer_profiles')->restrictOnDelete();
            $table->string('plan_code', 20);
            $table->integer('commission_bps');
            $table->bigInteger('gross_amount');
            $table->bigInteger('platform_amount');
            $table->bigInteger('organizer_amount');
            $table->char('currency', 3);
            $table->timestampTz('created_at');

            $table->index(['organizer_id', 'created_at']);
            $table->index('event_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payment_splits
                ADD CONSTRAINT payment_splits_sum_check CHECK (platform_amount + organizer_amount = gross_amount),
                ADD CONSTRAINT payment_splits_amounts_check CHECK (gross_amount > 0 AND platform_amount >= 0 AND organizer_amount >= 0),
                ADD CONSTRAINT payment_splits_commission_check CHECK (commission_bps BETWEEN 0 AND 5000),
                ADD CONSTRAINT payment_splits_currency_check CHECK (currency IN ('CDF','USD'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_splits');
        Schema::dropIfExists('plan_charges');

        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['commission_bps', 'featured_until']);
        });

        Schema::dropIfExists('plans');
    }
};
