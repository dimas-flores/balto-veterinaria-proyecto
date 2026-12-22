<?php
/** Reproduce el checkout simulado con entidades temporales y rollback. */
use Drupal\commerce_price\Price;
use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\LoggerChannel;
use Drupal\commerce\Response\NeedsRedirectException;
use Psr\Log\AbstractLogger;

$storage = \Drupal::entityTypeManager()->getStorage('commerce_order');
$original = $storage->loadUnchanged(71);
if (!$original || $original->get('payment_gateway')->target_id !== 'pago_simulado') {
  throw new RuntimeException('El pedido de referencia ya no usa pago simulado; no se ejecutó la prueba.');
}
$gateway = $original->get('payment_gateway')->entity;
if ($gateway->getPluginId() !== 'vet_simulated_manual') {
  throw new RuntimeException('La pasarela no es simulada.');
}
echo json_encode(['referencia' => 71, 'total' => $original->getTotalPrice()?->getNumber(),
  'total_pagado_guardado' => $original->getTotalPaid()?->getNumber(),
  'saldo_guardado' => $original->getBalance()?->getNumber()], JSON_UNESCAPED_UNICODE) . "\n";
$dispatcher = \Drupal::service('event_dispatcher');
$detached = [];
// No emitir avisos, correos ni boletas desde las entidades de prueba.
foreach ($dispatcher->getListeners() as $event => $listeners) {
  foreach ($listeners as $listener) {
    $object = is_array($listener) ? $listener[0] : $listener;
    $class = is_object($object) ? get_class($object) : (string) $object;
    if (preg_match('/balto_automation|balto_sunat|Mail|Receipt/i', $class)) {
      $detached[] = [$event, $listener, $dispatcher->getListenerPriority($event, $listener) ?? 0];
      $dispatcher->removeListener($event, $listener);
    }
  }
}
$capture = new class extends AbstractLogger {
  public array $messages = [];
  public function log($level, string|\Stringable $message, array $context = []): void {
    $this->messages[] = (string) $message;
  }
};
$channel = new LoggerChannel('checkout_probe');
$channel->setCurrentUser(\Drupal::currentUser());
$channel->setRequestStack(\Drupal::service('request_stack'));
$channel->addLogger($capture);
$transaction = \Drupal::database()->startTransaction();
$probePassed = FALSE;
try {
  $items = [];
  foreach ($original->getItems() as $source) {
    $item = \Drupal::entityTypeManager()->getStorage('commerce_order_item')->create([
      'type' => $source->bundle(), 'purchased_entity' => $source->getPurchasedEntity(),
      'quantity' => $source->getQuantity(), 'unit_price' => $source->getUnitPrice(), 'overridden_unit_price' => TRUE,
    ]);
    $item->save();
    $items[] = $item;
  }
  $order = $storage->create([
    'type' => $original->bundle(), 'store_id' => $original->getStoreId(), 'uid' => 0,
    'mail' => 'checkout-probe@example.invalid', 'order_items' => $items,
    'state' => 'draft', 'cart' => TRUE, 'payment_gateway' => 'pago_simulado',
    'checkout_flow' => $original->get('checkout_flow')->target_id, 'checkout_step' => 'payment',
  ]);
  $order->setData('vet_customer_name', 'Prueba temporal');
  $order->save();
  $flow = \Drupal::service('commerce_checkout.checkout_order_manager')->getCheckoutFlow($order)->getPlugin();
  foreach ($flow->getPanes() as $id => $candidate) {
    echo 'Panel: ' . $id . ' / ' . $candidate->getStepId() . ' / ' . (int) $candidate->isVisible() . "\n";
  }
  $pane = $flow->getPane('payment_process');
  echo 'Paso asignado al procesamiento: ' . $pane->getStepId() . "\n";
  echo 'Siguiente paso: ' . ($flow->getNextStepId($pane->getStepId()) ?: '(vacío)') . "\n";
  $property = new ReflectionProperty($pane, 'logger');
  $property->setValue($pane, $channel);
  $formState = new FormState();
  $formState->setBuildInfo(['form_id' => $flow->getFormId()]);
  $complete = ['actions' => ['next' => []]];
  try {
    $flow->buildForm([], $formState, 'payment');
    echo "El procesamiento devolvió un formulario sin redirección.\n";
  }
  catch (NeedsRedirectException $error) {
    echo "Redirección del checkout capturada; se comprobará el estado guardado.\n";
  }
  catch (Throwable $error) {
    $capture->messages[] = get_class($error) . ': ' . $error->getMessage();
  }
  foreach ($capture->messages as $message) {
    foreach (getenv() as $name => $value) {
      if (preg_match('/TOKEN|SECRET|PASSWORD|API_KEY|HASH_SALT|ENCRYPTION_KEY/', $name) && strlen($value) > 5) {
        $message = str_replace($value, '[secreto omitido]', $message);
      }
    }
    echo 'EXCEPCIÓN CAPTURADA: ' . mb_substr($message, 0, 1200) . "\n";
  }
  // Commerce actualiza el total pagado al terminar la petición. Adelantar esa
  // actualización dentro de la transacción para comprobarla antes del rollback.
  \Drupal::service('commerce_payment.order_updater')->updateOrders();
  $order = $storage->loadUnchanged($order->id());
  echo json_encode(['estado_temporal' => $order->getState()->getId(), 'pagado_temporal' => $order->isPaid(),
    'total_pagado_temporal' => $order->getTotalPaid()?->getNumber(), 'saldo_temporal' => $order->getBalance()?->getNumber()], JSON_UNESCAPED_UNICODE) . "\n";
  $temporaryPayments = \Drupal::entityTypeManager()->getStorage('commerce_payment')->loadByProperties(['order_id' => $order->id(), 'state' => 'completed']);
  $probePassed = !$capture->messages && $order->getState()->getId() !== 'draft' && $order->isPaid() && count($temporaryPayments) === 1;
}
finally {
  try {
    // Vaciar la cola antes del rollback para que no guarde cambios después.
    \Drupal::service('commerce_payment.order_updater')->updateOrders();
  }
  finally {
    $transaction->rollBack();
    unset($transaction);
    foreach ($detached as [$event, $listener, $priority]) $dispatcher->addListener($event, $listener, $priority);
    $storage->resetCache();
  }
}
echo "Prueba revertida. El pedido 71 no se modificó. No se realizaron cobros.\n";
if (!$probePassed) throw new RuntimeException('La prueba de checkout simulado aún no pasó; revisar las excepciones capturadas.');
echo "OK: el checkout simulado llega a confirmación con un solo pago de prueba; sus registros temporales se revirtieron.\n";
