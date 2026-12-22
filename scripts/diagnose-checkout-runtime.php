<?php
/** Solo lectura: estado del pedido 71 y errores recientes sin credenciales. */
$sanitize = static function (string $text): string {
  foreach (getenv() as $name => $value) {
    if (preg_match('/TOKEN|SECRET|PASSWORD|API_KEY|HASH_SALT|ENCRYPTION_KEY/', $name) && strlen($value) > 5) {
      $text = str_replace($value, '[secreto omitido]', $text);
    }
  }
  $text = preg_replace('/Bearer\s+\S+|(?:APP_USR|TEST)-[A-Za-z0-9_-]+|[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[dato omitido]', $text);
  return mb_substr($text, 0, 1000);
};
$order = \Drupal::entityTypeManager()->getStorage('commerce_order')->load(71);
if ($order) {
  echo json_encode(['pedido_id' => 71, 'numero' => $order->getOrderNumber(), 'estado' => $order->getState()->getId(),
    'pasarela' => $order->get('payment_gateway')->target_id, 'paso' => $order->get('checkout_step')->value,
    'total' => $order->getTotalPrice()?->getNumber(), 'pagado' => $order->isPaid()], JSON_UNESCAPED_UNICODE) . "\n";
  $payments = \Drupal::entityTypeManager()->getStorage('commerce_payment')->loadByProperties(['order_id' => 71]);
  foreach ($payments as $payment) {
    echo json_encode(['pago_id' => $payment->id(), 'estado' => $payment->getState()->getId(),
      'pasarela' => $payment->getPaymentGatewayId(), 'importe' => $payment->getAmount()?->getNumber()], JSON_UNESCAPED_UNICODE) . "\n";
  }
}
$db = \Drupal::database();
if ($db->schema()->tableExists('watchdog')) {
  $query = $db->select('watchdog', 'w')->fields('w', ['wid', 'type', 'message', 'variables', 'timestamp'])
    ->condition('severity', 3, '<=')->orderBy('wid', 'DESC')->range(0, 12);
  foreach ($query->execute() as $row) {
    $vars = @unserialize($row->variables, ['allowed_classes' => FALSE]);
    $replacements = [];
    foreach (is_array($vars) ? $vars : [] as $key => $value) {
      if (is_scalar($value)) $replacements[$key] = (string) $value;
    }
    echo json_encode(['registro' => $row->wid, 'tipo' => $row->type, 'fecha_utc' => gmdate('c', (int) $row->timestamp),
      'error' => $sanitize(strtr($row->message, $replacements))], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
  }
}
else echo "El registro de errores de Drupal no está habilitado.\n";
echo "Diagnóstico de lectura terminado. No se reintentó ni confirmó ningún pago.\n";
