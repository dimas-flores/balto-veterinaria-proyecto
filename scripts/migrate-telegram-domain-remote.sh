#!/usr/bin/env bash
set -euo pipefail
umask 077
stage_dir=$(cd "$(dirname "$0")" && pwd)
cd /opt/balto-veterinaria
[[ $EUID == 0 ]] || { echo 'Se requiere sudo.' >&2;exit 1; }
expected=$(cat "$stage_dir/expected-caddy.sha256")
actual=$(sha256sum deploy/Caddyfile | cut -d ' ' -f 1)
[[ $actual == "$expected" ]] || { echo 'La configuración cambió. Repetir la inspección antes de migrar.' >&2;exit 1; }
secret=$(docker compose exec -T proxy printenv BALTO_TELEGRAM_WEBHOOK_SECRET)
[[ $secret =~ ^[a-f0-9]{64}$ ]] || { echo 'No se encontró el secreto de Telegram del proxy.' >&2;exit 1; }
backup_dir=$(mktemp -d /opt/balto-veterinaria/backups/telegram-domain-XXXXXXXX)
cp -p .env "$backup_dir/environment.env"
cp -p deploy/Caddyfile "$backup_dir/Caddyfile"
python3 "$stage_dir/telegram-domain-config.py" "$stage_dir" "$PWD"
wait_n8n() {
 for attempt in $(seq 1 200);do
  if curl -fsS --max-time 2 http://127.0.0.1:5678/healthz >/dev/null 2>&1;then
   # El webhook del chat confirma que terminó el registro de los flujos.
   local status
   status=$(curl -sS --max-time 15 -o "$backup_dir/chat-health.json" -w '%{http_code}' -H 'Origin: https://balto.mijaelflores.dev' -H 'Content-Type: application/json' --data '{"message":"hola","noAi":true}' http://127.0.0.1:5678/webhook/chat) || status=000
   if [[ $status == 200 ]];then return 0;fi
  fi
  if ((attempt % 10 == 0));then echo "Esperando n8n: $attempt de 200…";fi
  sleep 3
 done
 return 1
}
register() {
 docker compose cp "$stage_dir/register-telegram-webhook.cjs" n8n:/tmp/balto-register-telegram.cjs >/dev/null
 printf '%s' "$secret" | docker compose exec -T n8n node /tmp/balto-register-telegram.cjs "$1"
}
changed=0
rollback() {
 result=$?
 trap - EXIT INT TERM
 if ((result && changed));then
  echo "La migración falló. Restaurando configuración desde $backup_dir" >&2
  set +e
  cat "$backup_dir/environment.env" > .env
  cat "$backup_dir/Caddyfile" > deploy/Caddyfile
  docker compose exec -T proxy caddy reload --config /etc/caddy/Caddyfile
  docker compose up -d --no-deps --force-recreate n8n
  if wait_n8n;then register 'https://baltovet.mooo.com/webhook/balto-bot-webhook/webhook';fi
 fi
 rm -f "$stage_dir/candidate.env"
 exit "$result"
}
trap rollback EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
changed=1
cat "$stage_dir/candidate.Caddyfile" > deploy/Caddyfile
docker compose exec -T proxy caddy validate --config /etc/caddy/Caddyfile
docker compose exec -T proxy caddy reload --config /etc/caddy/Caddyfile
web_status=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' https://balto.mijaelflores.dev/)
[[ $web_status == 200 ]] || { echo 'La web no respondió HTTP 200.' >&2;exit 1; }
bot_status=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data '{}' https://balto.mijaelflores.dev/webhook/balto-bot-webhook/webhook)
[[ $bot_status == 403 ]] || { echo 'La ruta no rechazó una petición sin secreto.' >&2;exit 1; }
cat "$stage_dir/candidate.env" > .env
chmod 600 .env
echo 'Recreando n8n con la dirección nueva; espera al final del proceso…'
docker compose up -d --no-deps --force-recreate n8n
wait_n8n
echo 'Registrando la dirección nueva en Telegram sin mostrar las claves…'
register 'https://balto.mijaelflores.dev/webhook/balto-bot-webhook/webhook'
printf 'Migración terminada. Web HTTP 200; ruta sin secreto HTTP 403. Respaldo: %s\n' "$backup_dir"
printf 'Prueba /stock y /pedidos en tu bot. El editor sigue en https://3.211.103.160/\n'
