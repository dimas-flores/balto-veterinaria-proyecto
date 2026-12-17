<?php
use Drupal\commerce_payment\Entity\PaymentGateway;
if (!PaymentGateway::load('mercado_pago_live')) {
  PaymentGateway::create([
    'id' => 'mercado_pago_live', 'label' => 'Mercado Pago real', 'status' => FALSE,
    'plugin' => 'balto_mercado_pago_live', 'weight' => -50,
    'configuration' => ['display_label' => 'Pagar con Mercado Pago', 'mode' => 'live', 'collect_billing_information' => FALSE],
    'conditions' => [], 'conditionOperator' => 'AND',
  ])->save();
}
echo "Pasarela preparada. Permanece deshabilitada hasta completar configuración y verificación.\n";
