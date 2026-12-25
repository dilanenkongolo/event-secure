<?php

namespace App\Providers;

use App\Services\Payment\GatewayRegistry;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GatewayRegistry::class);

        // Fournisseur SMS : journal en développement (un agrégateur réel implémentera SmsSender)
        $this->app->bind(SmsSender::class, LogSmsSender::class);
    }

    public function boot(): void
    {
        // Attribut inconnu, relation chargée paresseusement ou valeur ignorée : erreur en développement
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configurePasswords();
        $this->configureRateLimiting();
    }

    /**
     * 12 caractères minimum, refusé s'il figure dans une fuite connue (M1, OWASP A07).
     * La vérification « uncompromised » interroge Have I Been Pwned par k-anonymat :
     * seuls les 5 premiers caractères de l'empreinte SHA-1 quittent le serveur.
     */
    private function configurePasswords(): void
    {
        Password::defaults(function () {
            $rule = Password::min(12)->max(255)->letters()->mixedCase()->numbers();

            return $this->app->runningUnitTests() ? $rule : $rule->uncompromised();
        });
    }

    private function configureRateLimiting(): void
    {
        // Couche grossière par IP ; le blocage fin e-mail + IP est fait par LoginThrottle
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Second facteur : 10 essais par minute et par IP, en plus des 5 essais par connexion en attente
        RateLimiter::for('mfa', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        // Anti-accaparement : création de commandes et tentatives de paiement limitées par compte
        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(10)->by('orders:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(10)->by('payments:'.$request->user()?->getAuthIdentifier()));

        // Scan : une porte traite au plus quelques billets par seconde ; au-delà, c'est un script
        RateLimiter::for('scan', fn (Request $request) => Limit::perMinute(120)->by('scan:'.$request->user()?->getAuthIdentifier()));

        // Exports CSV : requêtes lourdes, limitées par compte
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(5)->by('exports:'.$request->user()?->getAuthIdentifier()));

        // Formulaire de contact : 5 demandes par heure et par compte (anti-spam)
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)->by('contact:'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
