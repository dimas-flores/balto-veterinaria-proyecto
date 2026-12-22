<?php
/** Habilita la opción académica existente; no crea pagos ni cambia otras pasarelas. */
use Drupal\commerce_payment\Entity\PaymentGateway;

$gateway = PaymentGateway::load('pago_simulado');
if (!$gateway || $gateway->getPluginId() !== 'vet_simulated_manual') {
  throw new RuntimeException('No se encontró la pasarela simulada esperada. No se modificó ninguna pasarela.');
}
$configuration = $gateway->getPluginConfiguration();
$configuration['display_label'] = 'Pago simulado – No se realiza ningún cobro real';
$gateway->setPluginConfiguration($configuration);
$gateway->set('label', 'Pago simulado – No se realiza ningún cobro real');
$gateway->enable()->save();
echo "Pago simulado habilitado. No necesita credenciales y no realiza cobros.\n";
foreach (['mercado_pago_live', 'yape_coordinado', 'pago_simulado'] as $id) {
  $item = PaymentGateway::load($id);
  echo $id . ': ' . (!$item ? 'no existe' : ($item->status() ? 'activa' : 'desactivada')) . "\n";
}
