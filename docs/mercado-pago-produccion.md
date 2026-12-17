# Mercado Pago real: preparación pendiente de validación

Implementación separada de la pasarela de pruebas. No habilitada automáticamente.

Variables privadas de Drupal (en el .env del servidor, nunca en Git):
- BALTO_MERCADO_PAGO_ACCESS_TOKEN
- BALTO_MERCADO_PAGO_WEBHOOK_SECRET
- BALTO_MERCADO_PAGO_ALLOW_LIVE=false (mantener hasta validar)

Notificaciones de pagos en producción:
https://balto.mijaelflores.dev/payment/notify/mercado_pago_live

Configurar en Mercado Pago la URL y el evento de pagos, guardar su secreto en el servidor. El proxy debe permitir esta ruta hacia Drupal. Validar recepción, firma, consulta autenticada y reintentos antes de habilitar cobros.

Tras copiar código y reconstruir Drupal, limpiar caché y ejecutar:
`drush php:script /opt/balto/scripts/prepare-mercado-pago-live.php`

Falta probar con HTTP simulado y en integración: importes/referencias incorrectas, cuenta de prueba rechazada, firma incorrecta, duplicados, cancelados, retorno sin navegador, estados pendientes/rechazados, pedido y stock. Revisar concurrencia entre notificaciones y cancelaciones, reserva de inventario durante el pago externo y reconciliación automática antes de producción. Sintaxis PHP comprobada; no equivale a validación funcional.

No cambiar credenciales de pruebas por reales en el plugin anterior. No usar los pagos simulados para comprobar dinero recibido. Mantener las opciones simuladas fuera del checkout público cuando se active producción.
