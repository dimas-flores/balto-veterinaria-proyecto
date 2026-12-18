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
    $simulated = in_array($gateway_id, ['pago_simulado', 'mercado_pago_test'], TRUE);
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
      return $pane_form;
    }
    $pane_form['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $simulated ? $this->t('¡Pedido de demostración registrado!') : $this->t('¡Recibimos tu solicitud de pedido!')];
    $pane_form['number'] = ['#plain_text' => $this->t('Pedido @number · Total @total', ['@number' => $number, '@total' => $formatted_total])];
    $pane_form['status'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $cancelled ? $this->t('Pedido cancelado. No realices pagos para este pedido.') : ($simulated ? $this->t('Pago simulado – No se realiza ningún cobro real.') : ($this->order->isPaid() ? $this->t('Pago registrado por el establecimiento. Coordina el retiro con BALTO.') : $this->t('Pendiente de confirmación y pago. BALTO debe confirmar la disponibilidad y el total antes de que pagues.')))];
    if (!$simulated && !$cancelled) {
      $mp_test = $gateway_id === 'mercado_pago_test';
      $method = $mp_test ? 'Mercado Pago (prueba)' : ($gateway_id === 'yape_coordinado' ? 'Yape coordinado por WhatsApp' : 'Pagar al recoger');
      $pane_form['method'] = ['#type' => 'item', '#title' => $this->t('Medio elegido'), 'value' => ['#plain_text' => $method]];
      $instructions = $mp_test ? $this->t('Pago de prueba con Mercado Pago: no se realiza ningún cobro real. Coordina el retiro por WhatsApp.') : ($gateway_id === 'yape_coordinado'
        ? $this->t('Escríbenos primero. Después de confirmar tu pedido, te indicaremos cómo pagar por Yape. El pago se verificará en la aplicación del negocio; enviar una captura no lo confirma automáticamente.')
        : $this->t('Coordina la disponibilidad y la hora de retiro por WhatsApp. Pagarás en el local cuando recojas tu pedido.'));
      $pane_form['instructions'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $instructions];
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
    // Dentro del checkout: hereda el control de acceso del pedido.
    $receipt_rows = [];
    foreach ($this->order->getItems() as $item) {
      $price = $item->getTotalPrice();
      $receipt_rows[] = [$item->getTitle(), $item->getQuantity(), $price ? 'S/ ' . number_format((float) $price->getNumber(), 2) : ''];
    }
    $sunat = (array) $this->order->getData('balto_sunat');
    $etiquetas = ['aceptada' => 'Aceptada por SUNAT (ambiente de pruebas)', 'observada' => 'Aceptada con observaciones (ambiente de pruebas)', 'rechazada' => 'Rechazada por SUNAT (ambiente de pruebas)', 'no_enviada' => 'No enviada: SUNAT de pruebas no respondió'];
    $sunat_info = empty($sunat['estado']) ? [] : [
      '#type' => 'item', '#title' => $this->t('Boleta electrónica de prueba'),
      'value' => ['#plain_text' => trim(($sunat['documento'] ?? '') . ' · ' . ($etiquetas[$sunat['estado']] ?? $sunat['estado']))],
    ];
    $pane_form['demo_receipt'] = [
      '#type' => 'details', '#title' => $this->t('Ver comprobante de demostración'),
      'notice' => ['#markup' => '<h3>BALTO · Comprobante de demostración</h3><p><strong>SIN VALIDEZ TRIBUTARIA</strong></p><p>Ejemplo académico. No es una boleta ni una factura electrónica emitida ante SUNAT. Este documento no acredita por sí solo un pago.</p>'],
      'number' => ['#plain_text' => 'Referencia DEMO-' . $this->order->id()],
      'items' => ['#type' => 'table', '#header' => [$this->t('Producto'), $this->t('Cantidad'), $this->t('Importe')], '#rows' => $receipt_rows],
      'total' => ['#type' => 'item', '#title' => $this->t('Total del pedido'), 'value' => ['#plain_text' => $formatted_total]],
      'payment' => ['#type' => 'item', '#title' => $this->t('Estado'), 'value' => ['#plain_text' => $cancelled ? 'Cancelado' : ($simulated ? 'Demostración: pago ficticio' : ($this->order->isPaid() ? ($gateway_id === 'mercado_pago_test' ? 'Pago de prueba registrado' : 'Pago registrado') : 'Pendiente de pago'))]],
      'sunat' => $sunat_info,
      'pdf' => ['#type' => 'link', '#title' => $this->t('Descargar PDF'), '#url' => Url::fromRoute('vet_api.receipt_pdf', ['commerce_order' => $this->order->id()]), '#attributes' => ['class' => ['button']]],
    ];
    if ($gateway_id === 'yape_coordinado' && !$this->order->isPaid() && preg_match('/^9\d{8}$/', $phone)) {
        $receipt_message = $this->t('Hola, BALTO. Adjunto el comprobante de Yape del pedido @number por @total. Por favor, confirmen la recepción.', ['@number' => $number, '@total' => $formatted_total]);
        $pane_form['receipt'] = [
          '#type' => 'link',
          '#title' => $this->t('Enviar comprobante por WhatsApp'),
          '#url' => Url::fromUri('https://wa.me/51' . $phone, ['query' => ['text' => (string) $receipt_message]]),
          '#attributes' => ['class' => ['text-link'], 'target' => '_blank', 'rel' => 'noopener noreferrer'],
        ];
      }
      if (!empty($business['catalog_is_example'])) {
        $pane_form['example'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('El catálogo actual tiene productos, precios y existencias de ejemplo. No pagues basándote en esos importes; espera la confirmación de BALTO.')];
      }
    }
    return $pane_form;
  }

}
