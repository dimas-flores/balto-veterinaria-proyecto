<?php

declare(strict_types=1);

namespace Drupal\vet_api\Service;

use Drupal\commerce_order\Entity\OrderInterface;

/** Presentación compartida del seguimiento; nunca cambia pedidos ni pagos. */
final class OrderProgress {
  public const STEPS = ['validation' => 'Registrado', 'fulfillment' => 'En preparación', 'ready' => 'Listo para recoger', 'completed' => 'Entregado'];

  public static function build(OrderInterface $order): array {
    $state = $order->getState()->getId();
    $build = ['#type' => 'container', '#attributes' => ['class' => ['order-progress']], '#cache' => ['max-age' => 0],
      'title' => ['#type' => 'html_tag', '#tag' => 'h3', '#value' => t('Estado de tu pedido')]];
    if (in_array($state, ['draft', 'canceled'], TRUE)) {
      $build['status'] = ['#plain_text' => $state === 'canceled' ? t('Pedido cancelado. No realices pagos ni acudas a recogerlo.') : t('Compra todavía sin confirmar.')];
      return $build;
    }
    $current = array_search($state, array_keys(self::STEPS), TRUE);
    $items = [];
    $dates = (array) $order->getData('balto_progress_dates');
    if (!isset($dates['validation']) && $order->getPlacedTime()) $dates['validation'] = $order->getPlacedTime();
    foreach (self::STEPS as $key => $label) {
      $index = count($items);
      $attributes = ['class' => ['order-progress-step', $current !== FALSE && $index <= $current ? 'is-reached' : 'is-pending']];
      if ($key === $state) $attributes['aria-current'] = 'step';
      $copy = ['#type' => 'container', '#attributes' => ['class' => ['order-progress-copy']], 'label' => ['#type' => 'html_tag', '#tag' => 'span', '#value' => t($label)]];
      if (!empty($dates[$key])) {
        $date = (int) $dates[$key];
        $copy['date'] = ['#type' => 'html_tag', '#tag' => 'time', '#value' => \Drupal::service('date.formatter')->format($date, 'custom', 'd/m/Y · H:i', 'America/Lima'), '#attributes' => ['datetime' => gmdate('c', $date)]];
      }
      $items[] = ['#type' => 'container', '#attributes' => $attributes, 'copy' => $copy];
    }
    $build['steps'] = ['#theme' => 'item_list', '#list_type' => 'ol', '#items' => $items, '#attributes' => ['class' => ['order-progress-list']]];
    $build['payment'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $order->isPaid() ? t('Pago registrado') : t('Pago pendiente. El estado de preparación no confirma el pago.')];
    if ($state === 'ready') $build['pickup'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => t('Tu pedido está listo. Puedes coordinar el recojo con BALTO.')];
    return $build;
  }
}
