<?php
/** Activa los cuatro medios elegidos sin crear pagos ni reemplazar credenciales. */
use Drupal\commerce_payment\Entity\PaymentGateway;

$expected = [
  'mercado_pago_live' => ['balto_mercado_pago_live', 'Mercado Pago Checkout Pro'],
  'yape_coordinado' => ['vet_coordinated_manual', 'Yape coordinado'],
  'pagar_al_recoger' => ['vet_coordinated_manual', 'Pagar al recoger en BALTO'],
  'pago_simulado' => ['vet_simulated_manual', 'Pago simulado – No se realiza ningún cobro real'],
];
$gateways = [];
foreach ($expected as $id => [$plugin, $label]) {
  $gateway = PaymentGateway::load($id);
  if (!$gateway || $gateway->getPluginId() !== $plugin) {
    throw new RuntimeException("Revisar $id: falta la pasarela esperada. No se modificó ninguna.");
  }
  $gateways[$id] = $gateway;
}
// Validar todo antes de guardar la primera pasarela.
if (getenv('BALTO_MERCADO_PAGO_ALLOW_LIVE') !== 'true'
    || !getenv('BALTO_MERCADO_PAGO_ACCESS_TOKEN')
    || !getenv('BALTO_MERCADO_PAGO_WEBHOOK_SECRET')) {
  throw new RuntimeException('Falta la configuración existente de Mercado Pago real. No se modificó ninguna pasarela.');
}
if (!is_file(DRUPAL_ROOT . '/modules/custom/vet_api/img/qr-yape.png')) {
  throw new RuntimeException('Falta la imagen QR de Yape. No se modificó ninguna pasarela.');
}
$transaction = \Drupal::database()->startTransaction();
try {
  foreach ($gateways as $id => $gateway) {
    $gateway->enable()->save();
  }
}
catch (\Throwable $error) {
  $transaction->rollBack();
  throw $error;
}
unset($transaction);
foreach ($expected as $id => [$plugin, $label]) {
  echo $label . ': activa (' . $id . ")\n";
}
foreach (PaymentGateway::loadMultiple() as $id => $gateway) {
  if (!isset($expected[$id]) && $gateway->status()) {
    echo 'Otra pasarela ya activa, conservada: ' . $id . "\n";
  }
}
echo "QR de Yape presente. No se crearon cobros ni se modificaron pedidos.\n";
