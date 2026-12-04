#!/bin/bash

set -Eeuo pipefail

trap 'printf "Development environment setup failed at line %s.\n" "$LINENO" >&2' ERR

readonly PROJECT_DIRECTORY="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
cd "$PROJECT_DIRECTORY"

if ! command -v docker >/dev/null 2>&1; then
    printf "Docker is required to set up the development environment.\n" >&2
    exit 1
fi

if ! docker info >/dev/null 2>&1; then
    printf "Docker is not running. Start Docker and try again.\n" >&2
    exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
    printf "Docker Compose is required to set up the development environment.\n" >&2
    exit 1
fi

existing_install=false
if [[ -f .env || -f database/database.sqlite ]]; then
    existing_install=true
fi

# Match Sail's user and group defaults before vendor/bin/sail is available.
export WWWUSER="${WWWUSER:-$(id -u)}"
export WWWGROUP="${WWWGROUP:-$(id -g)}"

# Build the Sail image and install Composer dependencies with its PHP runtime.
docker compose run --build --rm --no-deps -T laravel.test \
    composer install --no-interaction --prefer-dist

# Start the development environment
./vendor/bin/sail up -d

# Protect existing local data from an unattended migrate:fresh
if [[ "$existing_install" == true ]]; then
    ./vendor/bin/sail artisan app:install
else
    ./vendor/bin/sail artisan app:install --force
fi

# Generate local AI agent guidelines, skills, and MCP configuration
./vendor/bin/sail artisan boost:install

printf "Development environment setup complete. Follow the steps in 'Importing Data' to refresh the dataset.\n"
