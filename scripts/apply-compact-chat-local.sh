#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ -n "${DOCKER_HOST:-}" && "${DOCKER_HOST}" != unix://* ]]; then
  echo 'Ejecuta este script contra Docker local.' >&2
  exit 1
fi
# Instalar la API primero. No reiniciar n8n si la comprobación falla.
docker compose up -d --no-deps --build drupal
docker compose exec -T drupal drush cr
docker compose cp tests/chat-compact-drupal.php drupal:/tmp/chat-compact-drupal.php
docker compose exec -T drupal drush php:script /tmp/chat-compact-drupal.php
docker compose restart n8n
echo 'Actualización aplicada. Espera al mensaje Editor is now accessible en:'
echo 'docker compose logs -f --tail=5 n8n'
echo 'Después abre http://localhost:5678/workflow/baltoChatbot'
