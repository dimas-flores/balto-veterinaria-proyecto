#!/usr/bin/env bash
# Solo lectura. El token se usa dentro de AWS y nunca se imprime.
set -euo pipefail
umask 077
mkdir -p "$HOME/.local/share/balto-dev/aws-inspection"
output_dir=$(mktemp -d "$HOME/.local/share/balto-dev/aws-inspection/telegram-check-XXXXXXXX")
ssh -F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10 ubuntu@3.211.103.160 'bash -s' > "$output_dir/status.txt" <<'REMOTE'
set -eu
cd /opt/balto-veterinaria
sudo docker compose ps n8n proxy
sudo docker compose exec -T n8n node -e '
(async()=>{
 const token=process.env.TELEGRAM_BOT_TOKEN;
 if(!token)throw Error("Token no configurado");
 const info=await fetch("https://api.telegram.org/bot"+token+"/getWebhookInfo",{signal:AbortSignal.timeout(15000)}).then(r=>r.json());
 if(!info.ok)throw Error("Telegram rechazó la consulta");
 const x=info.result;
 console.log(JSON.stringify({registeredUrl:x.url,pending:x.pending_update_count,lastError:x.last_error_message,lastErrorDate:x.last_error_date,ip:x.ip_address,allowedUpdates:x.allowed_updates,configuredBase:process.env.WEBHOOK_URL,configuredN8nBase:process.env.N8N_WEBHOOK_URL,ownerChatConfigured:!!process.env.TELEGRAM_CHAT_ID},null,2));
 const me=await fetch("https://api.telegram.org/bot"+token+"/getMe",{signal:AbortSignal.timeout(15000)}).then(r=>r.json());
 if(me.ok)console.log("Bot: @"+me.result.username);
})().catch(()=>{console.error("No se pudo consultar Telegram; no se mostró el token.");process.exitCode=1;});'
sudo docker compose exec -T n8n n8n list:workflow --active=true
sudo docker compose logs --since=10m --tail=100 n8n
REMOTE
printf 'Diagnóstico Telegram guardado en: %s/status.txt\n' "$output_dir"
printf 'No se enviaron mensajes ni se cambió la configuración.\n'
