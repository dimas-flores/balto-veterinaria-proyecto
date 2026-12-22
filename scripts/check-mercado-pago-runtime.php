<?php
/** Diagnóstico de lectura: no crea preferencias, pagos ni pedidos. */
use Drupal\commerce_payment\Entity\PaymentGateway;

$configured = [];
foreach (['BALTO_MERCADO_PAGO_ACCESS_TOKEN', 'BALTO_MERCADO_PAGO_WEBHOOK_SECRET'] as $key) {
  $configured[$key] = (bool) getenv($key);
}
$live = getenv('BALTO_MERCADO_PAGO_ALLOW_LIVE') === 'true';
echo 'Cobros reales habilitados por entorno: ' . ($live ? 'sí' : 'no') . "\n";
echo 'Token configurado: ' . ($configured['BALTO_MERCADO_PAGO_ACCESS_TOKEN'] ? 'sí' : 'no') . "\n";
echo 'Secreto webhook configurado: ' . ($configured['BALTO_MERCADO_PAGO_WEBHOOK_SECRET'] ? 'sí' : 'no') . "\n";
foreach (['mercado_pago_live', 'mercado_pago_test'] as $id) {
  $gateway = PaymentGateway::load($id);
  echo $id . ': ' . (!$gateway ? 'no existe' : ($gateway->status() ? 'activa' : 'desactivada')) . "\n";
}
if ($live && $configured['BALTO_MERCADO_PAGO_ACCESS_TOKEN']) {
  try {
    // Solo GET /users/me. No imprimir el ID, token ni la respuesta del proveedor.
    \Drupal::service('balto_payments.mercado_pago_live')->sellerId();
    echo "Cuenta vendedora real de Perú: conexión correcta.\n";
  }
  catch (\Throwable) {
    echo "Cuenta vendedora: no se pudo validar; revisar configuración o disponibilidad del proveedor.\n";
  }
}
else {
  echo "Cuenta vendedora: consulta omitida porque producción no está configurada.\n";
}
echo "Diagnóstico terminado sin crear cobros ni modificar pedidos.\n";
