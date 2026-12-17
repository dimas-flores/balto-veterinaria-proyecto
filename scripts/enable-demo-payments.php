<?php

/** Habilitación explícita de pagos académicos; no procesa pedidos existentes. */
use Drupal\commerce_payment\Entity\PaymentGateway;

foreach ([
  'pago_simulado' => ['vet_simulated_manual', 'Demostración: pago aprobado — sin cobro real'],
  'pago_simulado_rechazado' => ['vet_simulated_declined', 'Demostración: pago rechazado — sin cobro real'],
] as $id => [$plugin, $label]) {
  $gateway = PaymentGateway::load($id) ?: PaymentGateway::create(['id' => $id]);
  $gateway->set('label', $label);
  $gateway->setPluginId($plugin);
  $gateway->setPluginConfiguration([
    'display_label' => $label, 'mode' => 'n/a', 'collect_billing_information' => FALSE,
    'instructions' => ['value' => 'Demostración académica. No se realiza ningún cobro ni transferencia.', 'format' => 'plain_text'],
  ]);
  $gateway->set('weight', $id === 'pago_simulado' ? -40 : -30);
  $gateway->enable()->save();
  echo "$label habilitado.\n";
}
