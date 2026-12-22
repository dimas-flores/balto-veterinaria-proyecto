#!/usr/bin/env bash
# Recupera código y datos públicos de configuración; no lee .env ni credenciales.
set -euo pipefail
umask 077
root_dir=$(cd "$(dirname "$0")/.." && pwd)
snapshot_root="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$snapshot_root"
snapshot_dir=$(mktemp -d "$snapshot_root/snapshot-XXXXXXXX")
ssh_options=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
ssh "${ssh_options[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo tar -czf - drupal/web/modules/custom/vet_api/src/Controller/ApiController.php drupal/web/modules/custom/vet_api/vet_api.routing.yml scripts/n8n-start.sh scripts/n8n-prepare.cjs drupal/Dockerfile' > "$snapshot_dir/source.tar.gz"
tar -xzf "$snapshot_dir/source.tar.gz" -C "$snapshot_dir"
ssh "${ssh_options[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo docker compose exec -T n8n node -e '\''console.log(JSON.stringify({webhook:process.env.WEBHOOK_URL,origin:process.env.CHAT_ALLOWED_ORIGIN,drupal:process.env.DRUPAL_BASE_URL,geminiEnabled:process.env.GEMINI_ENABLED,telegramConfigured:!!process.env.TELEGRAM_BOT_TOKEN,chatConfigured:!!process.env.TELEGRAM_CHAT_ID,orderSecretConfigured:!!process.env.BALTO_N8N_SECRET}))'\''' > "$snapshot_dir/public-settings.json"
printf 'Inspección guardada en: %s\n' "$snapshot_dir"
printf 'No se modificó AWS. No se copiaron credenciales ni .env.\n'
