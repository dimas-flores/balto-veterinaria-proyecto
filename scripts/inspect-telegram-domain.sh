#!/usr/bin/env bash
# Solo lectura: configuración del proxy y direcciones públicas de Telegram.
set -euo pipefail
umask 077
root_dir="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$root_dir"
output_dir=$(mktemp -d "$root_dir/telegram-domain-XXXXXXXX")
ssh_options=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
ssh "${ssh_options[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo docker compose exec -T proxy cat /etc/caddy/Caddyfile' > "$output_dir/Caddyfile"
ssh "${ssh_options[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo docker compose exec -T n8n node -e '\''console.log(JSON.stringify({webhook:process.env.WEBHOOK_URL,n8nWebhook:process.env.N8N_WEBHOOK_URL,editor:process.env.N8N_EDITOR_BASE_URL,origin:process.env.CHAT_ALLOWED_ORIGIN,telegramConfigured:!!process.env.TELEGRAM_BOT_TOKEN}))'\''' > "$output_dir/public-settings.json"
printf 'Configuración guardada en: %s\n' "$output_dir"
printf 'No se modificó el servidor ni se consultó el token de Telegram.\n'
