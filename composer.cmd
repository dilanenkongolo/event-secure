@echo off
rem Lance "composer" dans le conteneur php : Composer n'a pas besoin d'etre installe sur la machine.
rem Exemples (PowerShell ou invite de commandes, depuis la racine du projet) :
rem   .\composer install
rem   .\composer require vendor/paquet
cd /d "%~dp0"
docker compose exec php composer %*
