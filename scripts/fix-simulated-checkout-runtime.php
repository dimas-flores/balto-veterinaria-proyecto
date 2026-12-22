<?php
/** Corrige el recorrido, sin crear pagos ni finalizar compras. */
use Drupal\commerce_checkout\Entity\CheckoutFlow;
use Drupal\commerce_price\Price;

$storage = \Drupal::entityTypeManager()->getStorage('commerce_order');
$order = $storage->loadUnchanged(71);
if (!$order || $order->getState()->getId() !== 'draft' || $order->get('payment_gateway')->target_id !== 'pago_simulado') {
  throw new RuntimeException('El pedido 71 cambió; revisar antes de continuar. No se modificó.');
}
$flow = $order->get('checkout_flow')->entity;
if (!$flow || $flow->getPluginId() !== 'vet_checkout') {
  throw new RuntimeException('El flujo no es el esperado. No se modificó.');
}
$plugin = $flow->getPlugin();
$configuration = $plugin->getConfiguration();
echo 'Paso de pago anterior: ' . ($configuration['panes']['payment_process']['step'] ?? '(vacío)') . "\n";
echo 'Paso de confirmación anterior: ' . ($configuration['panes']['vet_order_confirmation']['step'] ?? '(vacío)') . "\n";
$configuration['panes']['payment_process']['step'] = 'payment';
$configuration['panes']['vet_order_confirmation']['step'] = 'complete';
$configuration['panes']['completion_message']['step'] = '_disabled';
$payments = \Drupal::entityTypeManager()->getStorage('commerce_payment')->loadByProperties(['order_id' => 71]);
$transaction = \Drupal::database()->startTransaction();
try {
  $plugin->setConfiguration($configuration);
  $flow->save();
  if (!$payments) {
    // Solo importes derivados de este borrador simulado; nunca un pago real.
    $total = $order->getTotalPrice();
    $order->setTotalPaid(new Price('0', $total->getCurrencyCode()));
    $order->set('balance', $total);
    $order->set('checkout_step', 'order_information');
    $order->unlock();
    $order->save();
    echo "Saldo del borrador simulado 71 recalculado: no pagado.\n";
  }
  else {
    echo "El pedido tiene pagos: no se cambió su saldo.\n";
  }
}
catch (Throwable $error) {
  $transaction->rollBack();
  throw $error;
}
unset($transaction);
echo "Paso de pago: payment. Confirmación: complete. No se creó ni aprobó ningún pago.\n";
