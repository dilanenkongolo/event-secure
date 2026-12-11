#!/bin/sh
# Crée la base de test utilisée par Pest (tests fonctionnels sur PostgreSQL réel).
# Exécuté une seule fois, à la première initialisation du volume postgres_data.
set -eu

TEST_DB="${POSTGRES_TEST_DB:-event_test}"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-EOSQL
    CREATE DATABASE "${TEST_DB}" OWNER "${POSTGRES_USER}";
EOSQL

# Extensions utiles (UUID, recherche insensible à la casse) sur les deux bases
for db in "$POSTGRES_DB" "$TEST_DB"; do
    psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$db" <<-EOSQL
        CREATE EXTENSION IF NOT EXISTS pgcrypto;
        CREATE EXTENSION IF NOT EXISTS citext;
EOSQL
done
