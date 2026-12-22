#!/usr/bin/env bash
# Ejecutar en la terminal local; no modifica la configuración del servidor.
set -uo pipefail
umask 077
cd "$(dirname "$0")/.." || exit 1
report_root="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$report_root"
report=$(mktemp -d "$report_root/full-review-XXXXXXXX")
ssh -F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10 ubuntu@3.211.103.160 'sudo bash -s' > "$report/runtime.txt" 2>&1 <<'REMOTE'
set -euo pipefail
cd /opt/balto-veterinaria
docker compose ps
docker compose exec -T n8n node -e 'const e=process.env;console.log(JSON.stringify({webhook:e.WEBHOOK_URL,editor:e.N8N_EDITOR_BASE_URL,origenes:e.CHAT_ALLOWED_ORIGIN,geminiHabilitado:e.GEMINI_ENABLED,claveGeminiConfigurada:!!e.GEMINI_API_KEY,modelo:e.GEMINI_MODEL},null,2))' </dev/null
docker compose exec -T n8n n8n list:workflow --active=true </dev/null
REMOTE
runtime_status=$?
cat "$report/runtime.txt"
python3 -u scripts/review-public-balto.py "$report/public.json" | tee "$report/public.txt"
public_status=${PIPESTATUS[0]}
printf 'Revisión guardada en: %s\n' "$report"
if ((runtime_status || public_status)); then
 echo 'Hay comprobaciones pendientes; revisaremos el informe.'
 exit 1
fi
echo 'Las comprobaciones de esta revisión pasaron.'
