#!/bin/sh
# Importaciones antes del servidor: evita dos procesos escribiendo SQLite a la vez.
set -eu
umask 077
trap 'rm -f /tmp/balto-credentials.json /tmp/balto-chatbot.json /tmp/balto-chat-datos.json /tmp/balto-chat-errores.json /tmp/balto-errors-enabled /tmp/balto-pedidos.json /tmp/balto-bot.json /tmp/balto-orders-enabled /tmp/balto-bot-enabled /tmp/balto-workflow.sha256' EXIT INT TERM
node /opt/balto/n8n-prepare.cjs
n8n import:credentials --input=/tmp/balto-credentials.json
marker=/home/node/.n8n/balto-workflow.sha256
if [ ! -f "$marker" ] || ! cmp -s "$marker" /tmp/balto-workflow.sha256; then
  n8n import:workflow --input=/tmp/balto-chat-errores.json
  if [ "$(cat /tmp/balto-errors-enabled)" = 1 ]; then n8n publish:workflow --id=baltoErroresChat; else n8n unpublish:workflow --id=baltoErroresChat || true; fi
  # Conservar el subflujo anterior como respaldo, pero el chat ya no lo llama.
  n8n unpublish:workflow --id=baltoDatosChat || true
  n8n import:workflow --input=/tmp/balto-chatbot.json
  n8n publish:workflow --id=baltoChatbot
  # Retirar el webhook anterior antes de publicar su reemplazo unificado.
  # El flujo anterior se conserva despublicado como respaldo.
  n8n unpublish:workflow --id=baltoPedidos || true
  n8n import:workflow --input=/tmp/balto-bot.json
  if [ "$(cat /tmp/balto-bot-enabled)" = 1 ]; then
    if n8n publish:workflow --id=baltoBot; then :; else
      echo 'No se pudo publicar Administración por Telegram. Si hay conflicto de webhook, archiva baltoPedidos en el editor antes de repetir la migración.' >&2
      exit 1
    fi
  else
    n8n unpublish:workflow --id=baltoBot || true
  fi
  cp /tmp/balto-workflow.sha256 "$marker"
fi
rm -f /tmp/balto-credentials.json /tmp/balto-chatbot.json /tmp/balto-chat-datos.json /tmp/balto-chat-errores.json /tmp/balto-errors-enabled /tmp/balto-pedidos.json /tmp/balto-bot.json /tmp/balto-orders-enabled /tmp/balto-bot-enabled /tmp/balto-workflow.sha256
trap - EXIT INT TERM
exec n8n start
