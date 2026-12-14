@echo off
rem Lance "php artisan" dans le conteneur php : PHP n'a pas besoin d'etre installe sur la machine.
rem Exemples (PowerShell ou invite de commandes, depuis la racine du projet) :
rem   .\artisan migrate:fresh --seed
rem   .\artisan test
rem   .\artisan route:list --path=api
cd /d "%~dp0"
docker compose exec php php artisan %*
