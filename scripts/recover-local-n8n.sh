#!/usr/bin/env bash
# Recuperación explícita del acceso local, con copia privada previa.
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
if [[ -n "${DOCKER_HOST:-}" && "${DOCKER_HOST}" != unix://* ]]; then
  echo 'Este script solo debe ejecutarse contra Docker local.' >&2
  exit 1
fi
backup_root="${HOME}/.local/share/balto-dev/n8n-recovery"
mkdir -p "$backup_root"
backup_dir=$(mktemp -d "$backup_root/backup-XXXXXXXX")
docker compose stop n8n
# Copiar SQLite y sus archivos auxiliares con el proceso detenido.
docker compose cp n8n:/home/node/.n8n/. "$backup_dir/"
echo "Respaldo privado guardado en: $backup_dir"
docker compose run --rm --no-deps --entrypoint n8n n8n user-management:reset
docker compose up -d n8n
echo 'Espera al arranque y abre http://localhost:5678/setup para configurar el propietario.'
