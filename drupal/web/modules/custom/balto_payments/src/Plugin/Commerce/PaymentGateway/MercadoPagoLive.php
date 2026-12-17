<?php

declare(strict_types=1);

namespace Drupal\balto_payments\Plugin\Commerce\PaymentGateway;

use Drupal\balto_payments\PluginForm\MercadoPagoLiveForm;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payment\Attribute\CommercePaymentGateway;
use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\OffsitePaymentGatewayBase;
use Drupal\commerce_price\Price;
use Drupal\balto_payments\Service\MercadoPagoLiveClient;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\HttpFoundation\Request;

#[CommercePaymentGateway(
  id: 'balto_mercado_pago_live',
  label: new TranslatableMarkup('Mercado Pago Checkout Pro real'),
  display_label: new TranslatableMarkup('Pagar con Mercado Pago'),
  modes: ['live' => new TranslatableMarkup('Producción')],
  forms: ['offsite-payment' => MercadoPagoLiveForm::class],
  requires_billing_information: FALSE,
)]
final class MercadoPagoLive extends OffsitePaymentGatewayBase {

  public function onReturn(OrderInterface $order, Request $request) {
    $this->confirm($order, (string) $request->query->get('payment_id', ''));
  }

  public function confirm(OrderInterface $order, string $id): void {
    if ($order->getState()->getId() === 'canceled'
        || $order->get('payment_gateway')->target_id !== $this->parentEntity->id()) {
      throw new PaymentGatewayException('El pedido no admite este pago.');
    }
    $client = \Drupal::service('balto_payments.mercado_pago_live');
    if ($id === '' || $id === 'null') {
      $id = $client->approvedPaymentId($order);
    }
    if (!preg_match('/^[1-9][0-9]{0,19}$/D', $id)) {
      throw new PaymentGatewayException('Mercado Pago todavía no confirmó el pago.');
    }
    $seller_id = $client->sellerId();
    $remote = $client->api('GET', '/v1/payments/' . $id);
    $total = $order->getTotalPrice();
    $amount = $remote['transaction_amount'] ?? NULL;
    $reference = MercadoPagoLiveClient::reference($order);
    if (!$total || !in_array($remote['external_reference'] ?? NULL, [$reference], TRUE)
        || (string) ($remote['collector_id'] ?? '') !== $seller_id
        || ($remote['live_mode'] ?? FALSE) !== TRUE || ($remote['status'] ?? NULL) !== 'approved'
        || (string) ($remote['id'] ?? '') !== $id || ($remote['currency_id'] ?? NULL) !== $total->getCurrencyCode()
        || !is_numeric($amount) || !$total->equals(new Price((string) $amount, $total->getCurrencyCode()))) {
      throw new PaymentGatewayException('El pago real no se pudo confirmar para este pedido.');
    }

    $lock = \Drupal::lock();
    $name = 'balto_mp_live_' . $order->id();
    if (!$lock->acquire($name)) {
      throw new PaymentGatewayException('El pago se está verificando. Inténtalo nuevamente.');
    }
    try {
      $storage = $this->entityTypeManager->getStorage('commerce_payment');
      $payments = $storage->loadByProperties([
        'order_id' => $order->id(),
        'payment_gateway' => $this->parentEntity->id(),
        'state' => 'completed',
      ]);
      if (!$payments) {
        $storage->create([
          'order_id' => $order->id(),
          'payment_gateway' => $this->parentEntity->id(),
          'payment_gateway_mode' => 'live',
          'test' => FALSE,
          'remote_id' => $id,
          'state' => 'completed',
          'amount' => $total,
        ])->save();
      }
    }
    finally {
      $lock->release($name);
    }
  }

  public function onNotify(Request $request) {
    $secret = (string) getenv('BALTO_MERCADO_PAGO_WEBHOOK_SECRET');
    $body = json_decode($request->getContent(), TRUE) ?: [];
    $id = (string) ($request->query->get('data_id') ?: ($body['data']['id'] ?? ''));
    $signature = [];
    foreach (explode(',', $request->headers->get('x-signature', '')) as $part) {
      $pair = explode('=', trim($part), 2);
      if (count($pair) === 2) $signature[$pair[0]] = $pair[1];
    }
    $requestId = $request->headers->get('x-request-id', '');
    $ts = $signature['ts'] ?? '';
    $manifest = "id:$id;request-id:$requestId;ts:$ts;";
    if (!$secret || !$requestId || !ctype_digit($ts) || !preg_match('/^[1-9][0-9]{0,19}$/D', $id)
      || !hash_equals(hash_hmac('sha256', $manifest, $secret), $signature['v1'] ?? '')) {
      return new \Symfony\Component\HttpFoundation\Response('', 401);
    }
    $client = \Drupal::service('balto_payments.mercado_pago_live');
    $remote = $client->api('GET', '/v1/payments/' . $id);
    if (($remote['status'] ?? '') !== 'approved') return new \Symfony\Component\HttpFoundation\Response('', 200);
    $orderId = $remote['metadata']['balto_order_id'] ?? NULL;
    $order = $orderId ? $this->entityTypeManager->getStorage('commerce_order')->load($orderId) : NULL;
    if (!$order || $order->get('payment_gateway')->target_id !== $this->parentEntity->id()
      || $order->getState()->getId() === 'canceled') return new \Symfony\Component\HttpFoundation\Response('', 409);
    $this->confirm($order, $id);
    \Drupal::service('commerce_payment.order_updater')->updateOrders();
    return new \Symfony\Component\HttpFoundation\Response('', 200);
  }

}
