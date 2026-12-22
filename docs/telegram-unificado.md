# Administración por Telegram

El flujo `baltoBot`, llamado «BALTO · Administración por Telegram», reúne:
- Pedidos: webhook autenticado `balto-pedido`, con avisos normales o botones de pago coordinado.
- Inventario: consulta diaria de productos y alertas de stock bajo.
- Dueño: Telegram, validación del chat permitido, consultas y botones existentes.

Se redujo de 25 a 14 nodos: un envío con teclado opcional sustituye dos envíos y su condición; una sola decisión sustituye las dos condiciones de botones. La autorización y la lectura del comando comparten un paso, y stock/pedidos comparten una consulta HTTP con URLs internas fijas. La credencial baltoAdminApi incluye ambas cabeceras internas de autenticación, sin secretos en el export. Pedidos, inventario y comandos comparten preparación y envío de mensajes. Las respuestas a callbacks también comparten una operación; la actualización del aviso depende de si se confirmó un pago o se marcó una revisión. No se encadenan artificialmente los disparadores. Comparten un flujo y sus credenciales; cada rama mantiene su función.

Generación: `python scripts/generate-admin-workflow.py`.
Fuentes conservadas: `n8n/workflows/bot.json` y `pedidos.json`.
Export unificado: `n8n/workflows/admin-telegram.json`.
Prueba sin red: `node tests/admin-workflow-structure.cjs`.

Al reiniciar n8n, el arranque despublica `baltoPedidos` antes de importar el nuevo `baltoBot`. Así no compiten por el webhook. El flujo anterior permanece como respaldo, sin actividad. Se conserva el ID baltoBot y el webhookId del trigger de Telegram para las rutas existentes del proxy.

La administración solo se publica si hay secreto interno, token y chat configurados. Sin HTTPS público, el trigger de Telegram queda deshabilitado; las ramas de notificaciones mantienen el comportamiento anterior. Los botones de pago se ofrecen solo cuando el bot puede recibir callbacks.

Las pruebas comprueban lógica original, enlaces, credenciales, autenticación y selección de disparadores en cuatro configuraciones. No sustituyen una ejecución real del proveedor. No se han enviado mensajes ni confirmado pagos en estas pruebas.

El chat web sigue separado. El flujo técnico de errores también se conserva aparte porque usa Error Trigger.

## Migración de una instalación existente

En AWS, `publish:workflow` rechazó la administración unificada con «There is a conflict with one of the webhooks», aunque el flujo `baltoPedidos` se había despublicado. Archivar el flujo antiguo de avisos en el editor de AWS antes de migrar; no eliminarlo. Despublicar por sí solo no liberó la reserva de la ruta en esa instalación. El otro flujo sustituido, `baltoDatosChat`, también puede archivarse. Los tres flujos actuales se conservan. El despliegue sigue protegiendo los datos con respaldo y restauración.
