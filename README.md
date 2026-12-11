# EVENT SECURE

Plateforme sécurisée de billetterie événementielle (mémoire de Master 2 en sécurité informatique, RDC).

| Couche | Technologie |
|---|---|
| Frontend | Next.js (App Router, TypeScript) |
| API | Laravel 11 + Sanctum, `/api/v1` |
| Données | PostgreSQL 16 |
| Cache, verrous, files | Redis 7 + Horizon |
| Déploiement | Docker Compose |

Le dossier d'architecture validé se trouve dans [docs/architecture.html](docs/architecture.html).

## Prérequis

- Docker Desktop (backend WSL 2)
- Git

PHP, Composer et Node ne sont pas nécessaires sur la machine : tout tourne dans les conteneurs.

## Démarrage

```powershell
Copy-Item .env.example .env   # puis changer les mots de passe
docker compose up -d --build postgres redis
docker compose up -d --build
```

| URL | Service |
|---|---|
| http://localhost | Frontend Next.js |
| http://api.localhost | API Laravel |

Le worker Horizon et le planificateur démarrent avec le profil `app` :

```powershell
docker compose --profile app up -d
```

## Services

| Service | Rôle |
|---|---|
| `nginx` | Reverse proxy, en-têtes de sécurité |
| `next` | Frontend |
| `php` | API Laravel (php-fpm) |
| `worker` | Files d'attente (PDF, e-mails, SMS, réconciliation) |
| `scheduler` | Tâches planifiées |
| `postgres` | Base principale + base de test `event_test` |
| `redis` | Cache, rate limiting, verrous, files |

Seuls nginx (port 80) et PostgreSQL (port 5432) sont exposés, et uniquement sur `127.0.0.1`.
