<?php
/** Ejecutar con Drush en local. HTTP simulado y transacción revertida. */
use Drupal\balto_payments\Service\MercadoPagoLiveClient;
use Drupal\commerce_payment\Entity\PaymentGateway;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

$container = \Drupal::getContainer();
$old = $container->get('balto_payments.mercado_pago_live');
$envNames = ['BALTO_MERCADO_PAGO_ACCESS_TOKEN', 'BALTO_MERCADO_PAGO_ALLOW_LIVE'];
$originalEnv = [];
foreach ($envNames as $name) $originalEnv[$name] = getenv($name);
putenv('BALTO_MERCADO_PAGO_ACCESS_TOKEN=unit-fixture-not-a-real-token');
putenv('BALTO_MERCADO_PAGO_ALLOW_LIVE=true');
$mock = new MockHandler();
$container->set('balto_payments.mercado_pago_live', new MercadoPagoLiveClient(new Client(['handler' => HandlerStack::create($mock)])));
$transaction = \Drupal::database()->startTransaction();
try {
  $gateway = PaymentGateway::load('mercado_pago_live') ?: PaymentGateway::create([
    'id' => 'mercado_pago_live', 'label' => 'Fixture', 'plugin' => 'balto_mercado_pago_live',
    'configuration' => ['mode' => 'live'], 'status' => FALSE,
  ]);
  $gateway->save();
  $entities = \Drupal::entityTypeManager();
  $variation = $entities->getStorage('commerce_product_variation')->load(1);
  if (!$variation) throw new RuntimeException('Falta la variación de prueba');
  $initialStock = \Drupal::service('vet_api.catalog')->stock($variation);
  $item = $entities->getStorage('commerce_order_item')->create([
    'type' => 'default', 'purchased_entity' => $variation, 'quantity' => '1',
    'unit_price' => new \Drupal\commerce_price\Price('3.00', 'PEN'), 'overridden_unit_price' => TRUE,
  ]);
  $item->save();
  $order = $entities->getStorage('commerce_order')->create([
    'type' => 'default', 'store_id' => 1, 'uid' => 0, 'mail' => 'fixture@example.invalid',
    'order_items' => [$item], 'state' => 'draft', 'payment_gateway' => 'mercado_pago_live',
    'checkout_flow' => 'default', 'checkout_step' => 'payment', 'cart' => TRUE,
  ]);
  $order->save();
  $total = $order->getTotalPrice();
  $remote = ['id' => 789, 'external_reference' => MercadoPagoLiveClient::reference($order),
    'collector_id' => 55, 'live_mode' => TRUE, 'status' => 'approved',
    'transaction_amount' => (float) $total->getNumber(), 'currency_id' => 'PEN'];
  for ($i = 0; $i < 2; $i++) {
    $mock->append(new Response(200, [], json_encode(['id' => 55, 'site_id' => 'MPE', 'tags' => []])), new Response(200, [], json_encode($remote)));
    $gateway->getPlugin()->confirm($order, '789');
  }
  $payments = $entities->getStorage('commerce_payment')->loadByProperties(['order_id' => $order->id(), 'state' => 'completed']);
  if (count($payments) !== 1) throw new RuntimeException('Pago duplicado o ausente');
  echo "OK: Un solo pago persistido al confirmar dos veces.\n";
  // Commerce difiere la actualización del total pagado hasta terminar la petición.
  \Drupal::service('commerce_payment.order_updater')->updateOrders();
  $stored = $entities->getStorage('commerce_order')->loadUnchanged($order->id());
  if (!$stored->isPaid()) throw new RuntimeException('Commerce no refleja el pago');
  echo "OK: Commerce refleja el pago completo.\n";
  echo 'DIAGNÓSTICO: estado del pedido=' . $stored->getState()->getId() . '; stock antes=' . $initialStock . '; después=' . \Drupal::service('vet_api.catalog')->stock($variation) . ".\n";
  echo "Pendiente verificar reserva y finalización con el checkout real.\n";
}
finally {
  $transaction->rollBack();
  $container->set('balto_payments.mercado_pago_live', $old);
  foreach ($originalEnv as $name => $value) putenv($value === FALSE ? $name : "$name=$value");
  \Drupal::entityTypeManager()->clearCachedDefinitions();
}
