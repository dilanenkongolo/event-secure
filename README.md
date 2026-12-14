# EVENT SECURE

Plateforme sécurisée de billetterie événementielle (mémoire de Master 2 en sécurité informatique, RDC).

| Couche | Technologie |
|---|---|
| Frontend | Next.js 16 (App Router, TypeScript) |
| API | Laravel 13 + Sanctum, `/api/v1` |
| Données | PostgreSQL 16 |
| Cache, verrous, files | Redis 7 + Horizon |
| Déploiement | Docker Compose (API et données), Node sur la machine hôte (frontend) |

Le dossier d'architecture validé se trouve dans [docs/architecture.html](docs/architecture.html).
Laravel 13 remplace Laravel 11 prévu au dossier : Laravel 11 ne reçoit plus de correctifs de sécurité depuis mars 2026.

## Prérequis

- Docker Desktop (backend WSL 2)
- Node.js 22 ou plus récent
- Git

PHP et Composer ne sont pas nécessaires sur la machine : ils tournent dans le conteneur `php`.
Ne tapez donc pas `php artisan …` directement : utilisez `.\artisan …` et `.\composer …` à la racine du projet
(fichiers `artisan.cmd` et `composer.cmd`, équivalents de `docker compose exec php php artisan …` et `docker compose exec php composer …` ;
ils marchent dans PowerShell sans modifier la politique d'exécution des scripts).

## Démarrage

Première installation :

```powershell
Copy-Item .env.example .env   # puis changer les mots de passe
Copy-Item backend\.env.example backend\.env
docker compose up -d --build
.\composer install
.\artisan key:generate
.\artisan migrate --seed
cd frontend; npm install
```

Ensuite, à chaque session :

```powershell
docker compose up -d
cd frontend; npm run dev
```

| URL | Service |
|---|---|
| http://localhost | Frontend Next.js (via nginx vers le port 3000 de l'hôte) |
| http://localhost/api/v1, /sanctum | API Laravel sur la même origine que le frontend (cookies Sanctum sans CORS) |
| http://api.localhost | API Laravel en accès direct (tests, curl) |

Le worker Horizon et le planificateur démarrent avec le profil `app` :

```powershell
docker compose --profile app up -d
```

## Données de démonstration et tests

```powershell
.\artisan migrate:fresh --seed   # rôles, lieux, catégories, comptes et événements de démo
.\artisan test                   # sur la base event_test, jamais sur la base de dev
```

Comptes créés par `DemoSeeder` (refusé en production), mot de passe `SEED_DEMO_PASSWORD` ou `EventSecure2026!` par défaut :

| E-mail | Rôle |
|---|---|
| admin@event-secure.test | admin |
| organisateur@event-secure.test | organizer (validé) |
| organisateur.attente@event-secure.test | client, demande d'organisateur en attente |
| agent@event-secure.test | controller |
| client@event-secure.test | client |

La double authentification (TOTP) est obligatoire pour les rôles organizer, controller et admin. À la première connexion, ces comptes sont envoyés vers « Sécurité du compte » pour scanner le QR Code avec une application d'authentification (Google Authenticator, Aegis…). `migrate:fresh --seed` la désactive de nouveau.

## Services Docker

| Service | Rôle |
|---|---|
| `nginx` | Reverse proxy, en-têtes de sécurité |
| `php` | API Laravel (php-fpm) |
| `worker` | Files d'attente (PDF, e-mails, SMS, réconciliation) |
| `scheduler` | Tâches planifiées |
| `postgres` | Base principale + base de test `event_test` |
| `redis` | Cache, sessions, rate limiting, verrous, files |

Next.js ne tourne pas dans Docker : sur une machine avec peu de mémoire, `next dev` en conteneur sous Windows est trop lent.

Seuls nginx (port 80) et PostgreSQL (port 5432) sont exposés, et uniquement sur `127.0.0.1`.
