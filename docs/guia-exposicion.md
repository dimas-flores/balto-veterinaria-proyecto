# Preparación para la exposición de Balto

## SQL

Archivo: `docs/consultas-exposicion.sql`. Son consultas de lectura preparadas, pendientes de ejecutar en la BD actual. Evitar mostrar datos personales de clientes.

En la terminal local:
```bash
cd ~/Projects/balto
docker compose exec drupal drush sql:cli
```
En AWS, conectarse primero por SSH y usar `/opt/balto-veterinaria` como carpeta. Si Docker requiere permisos, anteponer `sudo` a `docker`.

Dentro del cliente SQL, pegar las consultas del archivo. Salir con `exit`.

Qué explicar:
- `commerce_product_field_data`: nombre y publicación del producto; los datos traducibles están separados por idioma.
- `commerce_product_variation_field_data`: presentación vendible con SKU, precio y moneda; enlaza con el producto por `product_id`.
- `commerce_order`: cabecera del pedido, estado, moneda y total.
- `commerce_order_item`: las líneas del pedido con cantidad, variación y precio guardado al comprar.
- `commerce_payment`: pagos vinculados al pedido. Un pedido puede tener varios intentos de pago; el estado del pedido no sustituye al estado del pago.
- Los nombres y columnas se confirman con `SHOW TABLES` y `DESCRIBE`. `LEFT JOIN` permite mostrar también pedidos sin pagos. `LIMIT` acota la salida.

## Código de pagos

Archivos que mostrar:
- `drupal/web/modules/custom/balto_payments/src/PluginForm/MercadoPagoLiveForm.php`: genera la preferencia de Checkout Pro con el total calculado por Commerce y redirige al proveedor.
- `drupal/web/modules/custom/balto_payments/src/Service/MercadoPagoLiveClient.php`: comunicación autenticada con la API; obtiene el token del entorno.
- `drupal/web/modules/custom/balto_payments/src/Plugin/Commerce/PaymentGateway/MercadoPagoLive.php`: retorno y notificación, consulta del pago, verificación de importe/moneda/vendedor/referencia y registro del pago.
- `drupal/web/modules/custom/vet_api/src/Plugin/Commerce/CheckoutPane/OrderConfirmation.php`: confirmación del pedido y comprobante de demostración sin validez tributaria.

Explicación: el navegador no decide si se pagó. El backend consulta a Mercado Pago y verifica los datos del pago antes de registrarlo en Commerce. No mostrar `.env`, tokens ni secretos.

Estado comprobado en esta conversación: pasaron 15 comprobaciones aisladas con dobles. La prueba con Drupal registró un solo pago en dos confirmaciones, pero falló al comprobar el total pagado. Se ajustó para procesar las actualizaciones diferidas de Commerce; falta repetirla. No afirmar que los cobros reales están operativos ni desplegados. Faltan integración de inventario, notificaciones válidas y pruebas completas del checkout.

## n8n en AWS

El acceso al editor por `https://3.211.103.160/workflow/baltoChatbot` funcionó en las capturas. La terminal remota listó cinco flujos activos. Eso acredita configuración, no todas las respuestas del bot.

Comprobación actual, desde la carpeta del servidor:
```bash
sudo docker compose ps n8n
sudo docker compose exec -T n8n n8n list:workflow --active=true
```

Mostrar en el editor:
1. `BALTO · Chatbot web`: recibe el webhook, clasifica, consulta Drupal y devuelve la respuesta.
2. `BALTO · Consultar Drupal y responder`: obtiene datos reales de la tienda.
3. Pestaña Executions: una conversación actual exitosa y los datos que recorren los nodos, ocultando información privada.

Antes de exponer, preguntar desde la web pública por horarios y por el precio de un producto cuyo valor se vea en la tienda. Comparar la respuesta con Drupal. Probar una consulta sobre una mascota; hubo un desvío a precios reportado, y el ajuste local aún requiere confirmar su publicación en AWS. Telegram solo se demuestra con una prueba explícita y autorizada, pues envía mensajes.

## Recorrido sugerido

Mostrar producto en la tienda -> su fila en SQL -> compra simulada -> pedido y pago en SQL -> comprobante académico -> chat y su ejecución en n8n. Si se usa un cobro real, hacerlo únicamente tras completar la validación de la integración y distinguirlo del simulador.
