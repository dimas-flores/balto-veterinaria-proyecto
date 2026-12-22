#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
report="$HOME/.local/share/balto-dev/aws-inspection/gemini-runtime.txt"
mkdir -p "$(dirname "$report")"
set +e
ssh "${opts[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo docker compose exec -T n8n node' < scripts/check-gemini-runtime.cjs | tee "$report"
result=${PIPESTATUS[0]}
set -e
printf 'Diagnóstico sin claves guardado: %s\n' "$report"
exit "$result"
