<?php

declare(strict_types=1);

namespace Drupal\balto_payments\PluginForm;

use Drupal\balto_payments\Service\MercadoPagoLiveClient;
use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\commerce_payment\PluginForm\PaymentOffsiteForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\vet_api\Response\OffsitePaymentRedirect;

final class MercadoPagoLiveForm extends PaymentOffsiteForm {

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    $order = $this->entity->getOrder();
    $total = $order->getTotalPrice();
    if (!$total || (float) $total->getNumber() <= 0 || $total->getCurrencyCode() !== 'PEN') {
      throw new PaymentGatewayException('El pago requiere un total positivo en soles.');
    }
    $client = \Drupal::service('balto_payments.mercado_pago_live');
    $client->sellerId();
    if (parse_url($form['#return_url'], PHP_URL_SCHEME) !== 'https') {
      throw new PaymentGatewayException('El pago real requiere HTTPS.');
    }
    $preference = $client->api('POST', '/checkout/preferences', [
      'items' => $this->items($order, (float) $total->getNumber()),
      'payer' => array_filter(['email' => (string) $order->getEmail()]),
      'statement_descriptor' => 'BALTO VETERINARIA',
      'notification_url' => \Drupal::request()->getSchemeAndHttpHost() . '/payment/notify/mercado_pago_live',
      'metadata' => ['balto_order_id' => (string) $order->id()],
      'external_reference' => MercadoPagoLiveClient::reference($order),
      'back_urls' => [
        'success' => $form['#return_url'],
        'failure' => $form['#cancel_url'],
        'pending' => $form['#return_url'],
      ],
      'payment_methods' => ['excluded_payment_types' => [['id' => 'ticket'], ['id' => 'bank_transfer'], ['id' => 'atm']]],
    ]);
    $url = (string) ($preference['init_point'] ?? '');
    if (parse_url($url, PHP_URL_SCHEME) !== 'https'
        || parse_url($url, PHP_URL_HOST) !== 'www.mercadopago.com.pe') {
      throw new PaymentGatewayException('Mercado Pago no devolvió un enlace válido.');
    }
    throw new OffsitePaymentRedirect($url);
  }

  /**
   * Detalle real de los productos. Si no suma exactamente el total del pedido,
   * se agrega una línea de ajuste; si no se puede, se usa una sola línea.
   */
  private function items($order, float $total): array {
    $items = [];
    $sum = 0.0;
    foreach ($order->getItems() as $item) {
      $qty = (float) $item->getQuantity();
      $price = $item->getUnitPrice();
      $unit = $price ? round((float) $price->getNumber(), 2) : 0;
      if (!$price || $price->getCurrencyCode() !== 'PEN' || !is_finite($qty) || !is_finite($unit) || $qty <= 0 || $qty != floor($qty) || $unit <= 0) {
        $items = [];
        break;
      }
      $purchased = $item->getPurchasedEntity();
      $items[] = [
        'id' => $purchased && method_exists($purchased, 'getSku') ? (string) $purchased->getSku() : (string) $item->id(),
        'title' => mb_substr((string) $item->getTitle(), 0, 250),
        'description' => 'Producto veterinario - BALTO Veterinaria, Juliaca',
        'category_id' => 'others',
        'quantity' => (int) $qty,
        'currency_id' => 'PEN',
        'unit_price' => $unit,
      ];
      $sum += $unit * $qty;
    }
    $diff = round($total - $sum, 2);
    if ($items && $diff > 0) {
      $items[] = ['id' => 'ajustes', 'title' => 'Envío y ajustes', 'description' => 'Ajustes del pedido', 'category_id' => 'others', 'quantity' => 1, 'currency_id' => 'PEN', 'unit_price' => $diff];
    }
    elseif (!$items || $diff < 0) {
      $items = [['title' => 'BALTO · Pedido', 'quantity' => 1, 'currency_id' => 'PEN', 'unit_price' => $total]];
    }
    return $items;
  }

}
