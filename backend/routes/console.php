<?php

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Notifications\EventReminder;
use App\Notifications\TicketsIssued;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use App\Services\Ticket\SigningKeyStore;
use App\Services\Ticket\TicketIssuer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ---------- Commandes et paiements (M5, M6) ----------

Artisan::command('orders:expire', function (OrderService $orders) {
    $this->info($orders->expireDue().' commande(s) expirée(s), places libérées.');
})->purpose('Expire les commandes non payées dans les délais et libère leurs places');

Artisan::command('payments:poll', function (PaymentService $payments) {
    $this->info($payments->pollPending().' paiement(s) revérifié(s) auprès de l’agrégateur.');
})->purpose('Revérifie les paiements en attente dont la notification n’est pas arrivée');

Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();
Schedule::command('payments:poll')->everyTwoMinutes()->withoutOverlapping();

// ---------- Billets (M7) ----------

Artisan::command('tickets:generate-key', function (SigningKeyStore $keys) {
    $key = $keys->generate();
    $this->info("Clé Ed25519 active : {$key->kid} (clé privée dans ".config('tickets.keys_path').')');
    $this->warn('Sauvegardez la clé privée hors du serveur : sans elle, les billets ne peuvent plus être signés avec ce kid.');
})->purpose('Crée une nouvelle clé de signature des billets et retire l’ancienne (rotation)');

Artisan::command('tickets:revoke-key {kid}', function (SigningKeyStore $keys, string $kid) {
    if (! $this->confirm("Révoquer {$kid} ? Tous les billets signés par cette clé seront refusés au contrôle.")) {
        return 1;
    }
    $keys->revoke($kid);
    $this->info("Clé {$kid} révoquée.");
})->purpose('Révoque une clé compromise');

Artisan::command('tickets:issue-missing', function (TicketIssuer $issuer) {
    $count = 0;
    Order::query()
        ->where('status', OrderStatus::Paid)
        ->where('paid_at', '<=', now()->subMinutes(2))
        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tickets')->whereColumn('tickets.order_id', 'orders.id'))
        ->orderBy('id')
        ->limit(100)
        ->get()
        ->each(function (Order $order) use ($issuer, &$count) {
            [$tickets, $issued] = $issuer->issueFor($order);
            if ($issued) {
                $count++;
                User::query()->findOrFail($order->user_id)->notify(new TicketsIssued($order));
            }
        });
    $this->info("{$count} commande(s) payée(s) régularisée(s).");
})->purpose('Émet les billets des commandes payées restées sans billets (filet de sécurité)');

Schedule::command('tickets:issue-missing')->everyFiveMinutes()->withoutOverlapping();

// ---------- Notifications (M9) ----------

Artisan::command('notifications:event-reminders', function () {
    $sent = 0;

    Event::query()
        ->where('status', EventStatus::Published)
        ->whereBetween('starts_at', [now()->addHours(20), now()->addHours(26)])
        ->with('venue')
        ->each(function (Event $event) use (&$sent) {
            // Détenteurs de billets valides, avec leur nombre de billets
            $holders = DB::table('tickets')
                ->join('orders', 'orders.id', '=', 'tickets.order_id')
                ->where('tickets.event_id', $event->id)
                ->where('tickets.status', TicketStatus::Valid->value)
                ->groupBy('orders.user_id')
                ->selectRaw('orders.user_id as user_id, count(*) as tickets')
                ->pluck('tickets', 'user_id');

            foreach ($holders as $userId => $count) {
                // Un seul rappel par compte et par événement, même si la commande tourne plusieurs fois
                if (Cache::add("event-reminder:{$event->id}:{$userId}", true, now()->addDays(3))) {
                    User::query()->find($userId)?->notify(new EventReminder($event, (int) $count));
                    $sent++;
                }
            }
        });

    $this->info("{$sent} rappel(s) envoyé(s).");
})->purpose('Rappel J-1 aux détenteurs de billets');

Schedule::command('notifications:event-reminders')->hourly()->withoutOverlapping();
