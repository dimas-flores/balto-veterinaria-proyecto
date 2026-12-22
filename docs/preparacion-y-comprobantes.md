# Preparación y comprobantes de BALTO

El pago y la preparación son estados distintos. El recorrido `balto_pickup` conserva los estados existentes `draft`, `validation`, `completed` y `canceled`, y añade `fulfillment` y `ready`. No hace falta volver a guardar o renumerar pedidos históricos.

- Registrado (`validation`): la compra se confirmó y el stock quedó apartado.
- En preparación (`fulfillment`): el administrador empezó a preparar los productos.
- Listo para recoger (`ready`): se encola un correo al cliente.
- Entregado (`completed`): requiere que el pago esté registrado.

Desde el detalle administrativo del pedido, usar **Gestionar preparación y retiro**. El formulario solo permite el siguiente paso válido, comprueba permisos, incluye protección CSRF y bloquea actualizaciones simultáneas. Un pedido puede cancelarse desde el flujo nativo antes de entregarse. El stock conserva el descuento al registrar y la devolución al cancelar; preparar o entregar no lo descuenta otra vez.

## Aviso por correo

El correo usa el transporte SMTP ya configurado en Drupal. La cola `vet_pickup_notice` se procesa cada minuto con `/etc/cron.d/balto-pickup-notices`; el archivo de referencia está en `deploy/balto-pickup-notices.cron`. También puede procesarse con:

```sh
sudo docker compose exec -T -u www-data drupal drush queue:run vet_pickup_notice --time-limit=20
```

La información se guarda en `balto_ready_notice` dentro de los datos del pedido. El formulario administrativo muestra si el aviso está pendiente, aceptado por el transporte o falló. Hay tres intentos. No se manda un aviso pendiente si el pedido dejó de estar listo. Guardar de nuevo el pedido o reprocesar una tarea ya enviada no genera otro mensaje. La aceptación SMTP no garantiza que el mensaje llegue a la bandeja principal del destinatario.

## Historial y PDF

`/mis-pedidos` siempre consulta los pedidos del usuario autenticado; no acepta un UID del navegador. Muestra productos, importe, preparación, pago, detalle y PDF. Se enlaza desde el menú y la pestaña **Mis pedidos** de la cuenta. Las compras de invitado no se asignan automáticamente a una cuenta por coincidencia de correo: mantienen el acceso desde su sesión de compra.

El PDF incluye el logo, número de boleta beta, referencia de pedido, fecha, preparación, pago, productos, total y respuesta de SUNAT beta. Conserva **sin validez tributaria**, el acceso privado y la visualización `inline` en otra pestaña.

## Activación y pruebas

La imagen debe incluir los archivos nuevos antes de activar el recorrido:

```sh
sudo docker compose exec -T -u www-data drupal drush cr
sudo docker compose exec -T drupal drush php:script /opt/balto/scripts/enable-order-progress.php
```

`scripts/seed-phase4.php` también conserva el nuevo recorrido al volver a ejecutar la inicialización.

`tests/order-progress-drupal.php` prueba los estados, el stock, el aviso idempotente, tres fallos de correo, la privacidad del historial, el acceso al PDF y el formulario administrativo. Usa entidades temporales, correo simulado y una transacción revertida; no llama a pasarelas ni manda correos o avisos reales. Su pedido de referencia es el ID interno 80, número público 45.

Despliegue verificado: respaldo de fuentes e imagen anterior en `/opt/balto-veterinaria/backups/order-improvements-C6MGwj9O`.
