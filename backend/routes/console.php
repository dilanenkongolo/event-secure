<?php

use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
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
