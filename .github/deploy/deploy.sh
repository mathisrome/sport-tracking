#!/usr/bin/env bash
# Run on the server by .github/workflows/deploy.yaml: `deploy.sh <tag> <project folder>`.
# The folder holds the production .env (the app's secrets) and the compose.yaml the workflow has just
# copied there from compose.prod.yaml (docs/production.md).
set -euo pipefail

TAG="$1"
PROJECT_DIR="$2"

cd "$PROJECT_DIR"

# compose.yaml reads $TAG: the exported variable wins over the one in .env, which keeps the old tag
# until the database is migrated.
export TAG

docker compose pull

# The new image migrates the database in a throwaway container before it replaces the old one (the
# entrypoint migrates, then the command finds nothing left to do): if the migration fails, the script
# stops here and the old version keeps serving (except the encryption of health data: docs/production.md).
docker compose run --rm --no-deps -T php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

# The tag a `docker compose up` run by hand on the server will take.
if grep -q '^TAG=' .env; then
    sed -i "s/^TAG=.*/TAG=${TAG}/" .env
else
    printf '\nTAG=%s\n' "$TAG" >> .env
fi

docker compose up --detach --remove-orphans
# Waits for php only: the worker has no healthcheck, and some Compose versions fail `--wait` on it
# ("has no healthcheck configured").
docker compose up --detach --wait php
docker image prune --force
