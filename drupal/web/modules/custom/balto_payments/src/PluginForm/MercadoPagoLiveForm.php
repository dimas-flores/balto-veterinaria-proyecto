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
      'items' => [[
        'title' => 'BALTO · Pedido',
        'quantity' => 1,
        'currency_id' => 'PEN',
        'unit_price' => (float) $total->getNumber(),
      ]],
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

}
