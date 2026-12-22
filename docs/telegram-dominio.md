# Telegram en el dominio de Balto

Objetivo: `https://balto.mijaelflores.dev/webhook/balto-bot-webhook/webhook`.
El editor de n8n conserva `https://3.211.103.160/`.

Después de inspeccionar con `scripts/inspect-telegram-domain.sh`, ejecutar desde el equipo local:
`bash scripts/migrate-telegram-domain.sh`

El script comprueba el hash del Caddyfile inspeccionado, respalda Caddy y el entorno privado, traslada al sitio de Balto la ruta de Telegram con su comprobación de secreto, elimina el bloque del dominio antiguo y cambia únicamente las URLs públicas de webhooks en el entorno de n8n. Mantiene el editor y las claves. Recrea n8n, comprueba la web y el chat, y registra la URL en Telegram con el secreto externo del proxy, sin descartar actualizaciones pendientes. El proxy sigue adaptando el secreto externo al esperado por el disparador existente de n8n.

Comprueba HTTP 200 para la web y HTTP 403 para peticiones al webhook sin secreto, y que getWebhookInfo devuelva la URL nueva. No envía mensajes ni confirma pagos. Para la prueba final, el dueño envía `/stock` y `/pedidos` al bot. Si falla el script, restaura el entorno y el proxy y vuelve a registrar el destino anterior.

No eliminar la entrada de FreeDNS hasta comprobar el bot. La migración deja de depender del dominio antiguo, pero no entra en la cuenta de FreeDNS ni borra su registro DNS.

Si se elimina/recrea el disparador o se vuelve a publicar desde el editor y Telegram informa 403, comprobar el registro del secreto externo: el secreto automático de n8n no es el mismo que el secreto externo validado por Caddy. Un reinicio que conserva la URL registrada normalmente no necesita cambiar el registro. Este script registra explícitamente el secreto externo al terminar la migración.
