#!/bin/sh
# Comprueba el chat público y arranca n8n antes de una demostración.
set -eu
site=${1:-https://balto.mijaelflores.dev}
site=${site%/}
origin=${2:-$site}
response=$(curl --fail --silent --show-error --max-time 25 \
  --header 'Content-Type: application/json' \
  --header "Origin: $origin" \
  --data '{"message":"Hola"}' \
  "$site/webhook/chat")
printf '%s' "$response" | python3 -c 'import json,sys; data=json.load(sys.stdin); reply=data.get("reply", ""); print("Chat listo:", reply[:160]); sys.exit(0 if reply else 1)'
