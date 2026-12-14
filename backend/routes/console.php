<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\TicketsIssued;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use App\Services\Ticket\SigningKeyStore;
use App\Services\Ticket\TicketIssuer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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
