<?php

declare(strict_types=1);

namespace Drupal\vet_api\Plugin\Commerce\CheckoutPane;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\commerce_checkout\Attribute\CommerceCheckoutPane;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\CheckoutPaneBase;

/** Solo se muestra tras el control de acceso al checkout nativo de Commerce. */
#[CommerceCheckoutPane(id: 'vet_order_confirmation', label: new TranslatableMarkup('Confirmación y coordinación del pedido'), default_step: 'complete', wrapper_element: 'container')]
final class OrderConfirmation extends CheckoutPaneBase {

  public function buildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    $business = \Drupal::service('vet_api.business')->getBusiness();
    $gateway_id = $this->order->get('payment_gateway')->target_id;
    $simulated = $gateway_id === 'pago_simulado';
    $mp_test = $gateway_id === 'mercado_pago_test';
    $cancelled = $this->order->getState()->getId() === 'canceled';
    $number = $this->order->getOrderNumber();
    $total = $this->order->getTotalPrice();
    $formatted_total = \Drupal::service('commerce_price.currency_formatter')->format($total->getNumber(), $total->getCurrencyCode());
    $pane_form['#attributes']['class'][] = 'order-confirmation';
    $pane_form['#cache']['max-age'] = 0;
    if ($this->order->get('payment_gateway')->entity?->getPluginId() === 'balto_culqi_orders') {
      $paid = $this->order->isPaid();
      $pane_form['#attributes']['data-balto-payment-state'] = $cancelled ? 'canceled' : ($paid ? 'paid' : 'pending');
      $pane_form['#attached']['library'][] = 'balto_payments/status';
      $pane_form['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $paid ? $this->t('Pago confirmado') : $this->t('Pedido registrado, pago pendiente')];
      $pane_form['number'] = ['#plain_text' => $this->t('Pedido @number · Total @total', ['@number' => $number, '@total' => $formatted_total])];
      $pane_form['status'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $cancelled ? $this->t('El pedido está cancelado. No realices pagos.') : ($paid ? $this->t('Culqi confirmó tu pago automáticamente. BALTO preparará tu pedido para retiro.') : $this->t('Esperamos la confirmación de Culqi. El pedido se actualizará cuando el proveedor confirme el dinero recibido.'))];
      if (!$paid && !$cancelled && !$this->order->getData('balto_culqi_creation_started')) {
        $pane_form['resume'] = ['#type' => 'link', '#title' => $this->t('Continuar el pago pendiente'), '#url' => Url::fromRoute('commerce_checkout.form', ['commerce_order' => $this->order->id(), 'step' => 'payment']), '#attributes' => ['class' => ['button']]];
      }
      $pane_form['refresh'] = ['#type' => 'link', '#title' => $this->t('Actualizar estado del pedido'), '#url' => Url::fromRoute('commerce_checkout.form', ['commerce_order' => $this->order->id(), 'step' => 'complete']), '#attributes' => ['class' => ['text-link']]];
      if ($this->order->get('payment_gateway')->entity->getPlugin()->getMode() === 'test') {
        $pane_form['test'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Prueba de integración. No se ha realizado ningún cobro real.')];
      }
      $this->addReceipt($pane_form);
      return $pane_form;
    }
    $pane_form['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $cancelled ? $this->t('Pedido cancelado') : $this->t('¡Tu pedido @number está registrado!', ['@number' => $number])];
    $pane_form['number'] = ['#plain_text' => $this->t('Pedido @number · Total @total', ['@number' => $number, '@total' => $formatted_total])];
    $pane_form['status'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $cancelled ? $this->t('Pedido cancelado. No realices pagos para este pedido.') : ($mp_test ? ($this->order->isPaid() ? $this->t('Pago de prueba confirmado con Mercado Pago. No se realizó ningún cobro real.') : $this->t('Mercado Pago todavía no confirmó el pago de prueba.')) : ($simulated ? $this->t('Pago simulado – No se realiza ningún cobro real.') : ($this->order->isPaid() ? $this->t('Pago registrado. Coordina el retiro con BALTO.') : $this->t('Pedido registrado, pendiente de pago y verificación del establecimiento.'))))];
    if (!$simulated && !$cancelled) {
      $method = $mp_test ? 'Mercado Pago (prueba)' : ($gateway_id === 'mercado_pago_live' ? 'Mercado Pago' : ($gateway_id === 'yape_coordinado' ? 'Yape con QR' : 'Pagar al recoger'));
      $pane_form['method'] = ['#type' => 'item', '#title' => $this->t('Medio elegido'), 'value' => ['#plain_text' => $method]];
      $instructions = $mp_test ? $this->t('Pago de prueba con Mercado Pago: no se realiza ningún cobro real. Coordina el retiro por WhatsApp.') : ($gateway_id === 'yape_coordinado'
        ? $this->t('Escanea el código QR con tu app de Yape y paga exactamente @total. Luego sube aquí la captura del pago. BALTO confirmará tu pedido cuando vea el dinero en su Yape.', ['@total' => $formatted_total])
        : $this->t('Coordina la disponibilidad y la hora de retiro por WhatsApp. Pagarás en el local cuando recojas tu pedido.'));
      if ($this->order->isPaid()) {
        $instructions = $this->t('Tu pago ya está registrado. No vuelvas a pagar; coordina el retiro de tu pedido con BALTO.');
      }
      $pane_form['instructions'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $instructions];
      if ($gateway_id === 'yape_coordinado' && !$this->order->isPaid()) {
        $pane_form['yape_qr'] = [
          '#type' => 'container', '#attributes' => ['class' => ['yape-qr'], 'style' => 'text-align:center;margin:12px 0'],
          'img' => ['#type' => 'html_tag', '#tag' => 'img', '#attributes' => [
            'src' => '/modules/custom/vet_api/img/qr-yape.png', 'alt' => 'Código QR de Yape de BALTO para pagar ' . $formatted_total,
            'width' => '280', 'style' => 'max-width:100%;height:auto;border-radius:12px',
          ]],
          'monto' => ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Monto a pagar: @total', ['@total' => $formatted_total]), '#attributes' => ['style' => 'font-weight:bold;margin:6px 0 0']],
        ];
      }
      if ($gateway_id === 'yape_coordinado' && !$this->order->isPaid()) {
        $capture = (array) $this->order->getData('balto_yape_capture');
        $sent = !empty($capture['time']);
        $rejected = ($capture['status'] ?? '') === 'rechazada';
        $pane_form['yape_upload'] = [
          '#type' => 'container', '#attributes' => ['class' => ['yape-upload'], 'style' => 'text-align:center;margin:0 0 12px'],
          'state' => $sent ? ['#type' => 'html_tag', '#tag' => 'p', '#value' => $rejected ? $this->t('BALTO no encontró este pago en su Yape. Revisa el monto y envía otra captura, o escríbenos por WhatsApp.') : $this->t('Captura enviada. BALTO la está revisando.'), '#attributes' => ['style' => 'font-weight:bold;margin:0 0 6px']] : [],
          'link' => ['#type' => 'link', '#title' => $rejected ? $this->t('Enviar otra captura') : ($sent ? $this->t('Cambiar la captura enviada') : $this->t('Ya pagué: subir captura del pago')), '#url' => Url::fromRoute('vet_api.yape_receipt', ['commerce_order' => $this->order->id()]), '#attributes' => ['class' => $sent && !$rejected ? ['text-link'] : ['button']]],
        ];
      }
      $pane_form['pickup'] = ['#type' => 'item', '#title' => $this->t('Retiro en tienda'), 'value' => ['#plain_text' => ($business['addresses'][0] ?? '') . '. ' . ($business['consultation_schedule'] ?? '')]];
      // Solo información del pedido; no añadir correo, teléfono ni datos sensibles.
      $message = 'Hola, BALTO. Quisiera confirmar el pedido ' . $number . '. Total: ' . $formatted_total . '. Medio elegido: ' . $method . '. Retiro en tienda.';
      foreach ($this->order->getItems() as $index => $item) {
        if ($index >= 12) {
          $message .= "\nY otros productos del pedido.";
          break;
        }
        $message .= "\n" . $item->getQuantity() . ' × ' . mb_substr($item->getTitle(), 0, 100);
      }
      $phone = preg_replace('/\D/', '', $business['whatsapp'] ?? '');
      if (preg_match('/^9\d{8}$/', $phone)) {
        $pane_form['whatsapp'] = ['#type' => 'link', '#title' => $this->t('Coordinar pedido por WhatsApp'), '#url' => Url::fromUri('https://wa.me/51' . $phone, ['query' => ['text' => $message]]), '#attributes' => ['class' => ['button', 'order-whatsapp'], 'target' => '_blank', 'rel' => 'noopener noreferrer']];
      }
      if (!empty($business['catalog_is_example'])) {
        $pane_form['example'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('El catálogo actual tiene productos, precios y existencias de ejemplo. No pagues basándote en esos importes; espera la confirmación de BALTO.')];
      }
    }
    $this->addReceipt($pane_form);
    return $pane_form;
  }

  /** Comprobante visible para todos los medios dentro del checkout autorizado. */
  private function addReceipt(array &$pane_form): void {
    $state = $this->order->getState()->getId();
    $headlines = [
      'validation' => '¡Recibimos tu pedido @number!',
      'fulfillment' => 'Estamos preparando tu pedido @number',
      'ready' => '¡Tu pedido @number está listo para recoger!',
      'completed' => '¡Tu pedido @number fue entregado!',
      'canceled' => 'Tu pedido @number fue cancelado',
    ];
    $pane_form['title']['#value'] = $this->t($headlines[$state] ?? 'Tu pedido @number', ['@number' => $this->order->getOrderNumber()]);
    $pane_form['title']['#attributes']['class'][] = 'order-confirmation-title';
    $total = $this->order->getTotalPrice();
    $amount = \Drupal::service('commerce_price.currency_formatter')->format($total->getNumber(), $total->getCurrencyCode());
    $pane_form['summary'] = [
      '#type' => 'container', '#weight' => -40,
      '#attributes' => ['class' => ['order-confirmation-summary', 'order-state-' . $state]],
      'main' => ['#type' => 'container', '#attributes' => ['class' => ['order-confirmation-main']],
        'eyebrow' => ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Retiro en BALTO'), '#attributes' => ['class' => ['order-confirmation-eyebrow']]],
        'title' => $pane_form['title'],
        'status' => $pane_form['status'],
      ],
      'total' => ['#type' => 'container', '#attributes' => ['class' => ['order-confirmation-total']],
        'label' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => $this->t('Total del pedido')],
        'amount' => ['#type' => 'html_tag', '#tag' => 'strong', '#value' => $amount],
      ],
    ];
    unset($pane_form['title'], $pane_form['number'], $pane_form['status']);
    if ($state === 'completed') {
      $pane_form['instructions']['#type'] = 'html_tag';
      $pane_form['instructions']['#tag'] = 'p';
      $pane_form['instructions']['#value'] = $this->t('Gracias por confiar en BALTO. Si necesitas ayuda con tu compra, escríbenos e indica el número de pedido.');
      unset($pane_form['pickup'], $pane_form['example'], $pane_form['resume']);
      if (isset($pane_form['whatsapp'])) {
        $phone = preg_replace('/\D/', '', \Drupal::service('vet_api.business')->getBusiness()['whatsapp'] ?? '');
        $pane_form['whatsapp']['#title'] = $this->t('Ayuda con este pedido');
        $pane_form['whatsapp']['#attributes']['class'] = ['text-link', 'order-support'];
        $pane_form['whatsapp']['#url'] = Url::fromUri('https://wa.me/51' . $phone, ['query' => ['text' => 'Hola, BALTO. Tengo una consulta sobre el pedido ' . $this->order->getOrderNumber() . '.']]);
      }
    }
    $pane_form['progress'] = \Drupal\vet_api\Service\OrderProgress::build($this->order) + ['#weight' => -15];
    $sunat = (array) $this->order->getData('balto_sunat');
    $labels = [
      'aceptada' => 'Aceptada por SUNAT beta',
      'observada' => 'Aceptada con observaciones por SUNAT beta',
      'rechazada' => 'Rechazada por SUNAT beta',
      'no_enviada' => 'No enviada: SUNAT beta no respondió',
    ];
    $pane_form['document'] = [
      '#type' => 'container',
      '#weight' => -10,
      '#attributes' => ['class' => ['order-document']],
      'title' => ['#type' => 'html_tag', '#tag' => 'h3', '#value' => $this->t(empty($sunat['estado']) ? 'Comprobante de demostración' : 'Boleta electrónica de prueba')],
    ];
    if (!empty($sunat['documento'])) {
      $pane_form['document']['number'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('@document', ['@document' => $sunat['documento']]), '#attributes' => ['class' => ['order-document-number']]];
    }
    if (!empty($sunat['estado'])) {
      $pane_form['document']['status'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t($labels[$sunat['estado']] ?? 'Estado de SUNAT beta pendiente de revisión')];
    }
    $pane_form['document']['notice'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Documento de prueba, sin validez tributaria.'), '#attributes' => ['class' => ['order-document-notice']]];
    $pane_form['document']['#attributes']['aria-label'] = $this->t('Comprobante de tu pedido');
    $pane_form['document']['pdf'] = ['#type' => 'link', '#title' => $this->t('Ver comprobante PDF'), '#url' => Url::fromRoute('vet_api.receipt_pdf', ['commerce_order' => $this->order->id()]), '#attributes' => ['class' => ['button'], 'target' => '_blank', 'rel' => 'noopener']];
    $details = ['#type' => 'container', '#weight' => 0, '#attributes' => ['class' => ['order-confirmation-details']]];
    foreach (['method', 'instructions', 'pickup', 'yape_qr', 'yape_upload', 'whatsapp', 'receipt', 'example'] as $key) {
      if (isset($pane_form[$key])) { $details[$key] = $pane_form[$key]; unset($pane_form[$key]); }
    }
    if (count($details) > 3) $pane_form['details'] = $details;
    $pane_form['navigation'] = ['#type' => 'container', '#weight' => 20, '#attributes' => ['class' => ['order-confirmation-actions']]];
    $account = \Drupal::currentUser();
    if ($account->isAuthenticated() && (int) $this->order->getCustomerId() === (int) $account->id()) {
      $pane_form['navigation']['order'] = ['#type' => 'link', '#title' => $this->t('Ver mi pedido'), '#url' => Url::fromRoute('entity.commerce_order.user_view', ['user' => $account->id(), 'commerce_order' => $this->order->id()]), '#attributes' => ['class' => ['text-link']]];
    }
    if ($account->isAuthenticated()) {
      $pane_form['navigation']['history'] = ['#type' => 'link', '#title' => $this->t('Mis pedidos'), '#url' => Url::fromRoute('vet_api.my_orders'), '#attributes' => ['class' => ['text-link']]];
    }
    $pane_form['navigation']['shop'] = ['#type' => 'link', '#title' => $this->t('Seguir comprando'), '#url' => Url::fromRoute('vet_api.catalog'), '#attributes' => ['class' => ['text-link']]];
  }

}
