<?php

declare(strict_types=1);

namespace Drupal\vet_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\vet_api\Service\OrderProgress;

/** Historial filtrado siempre por el usuario autenticado, sin UID del navegador. */
final class OrderHistoryController extends ControllerBase {
  public function overview(): array {
    $uid = (int) $this->currentUser()->id();
    if (!$uid) throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    $storage = $this->entityTypeManager()->getStorage('commerce_order');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('uid', $uid)->condition('state', 'draft', '<>')->sort('placed', 'DESC')->sort('order_id', 'DESC')->pager(10)->execute();
    $build = ['#type' => 'container', '#attributes' => ['class' => ['order-history']], '#cache' => ['max-age' => 0]];
    $build['intro'] = ['#type' => 'html_tag', '#tag' => 'p', '#attributes' => ['class' => ['order-history-intro']], '#value' => $this->t('Tus compras, su preparación y tus comprobantes en un solo lugar.')];
    $build['guest_note'] = ['#type' => 'html_tag', '#tag' => 'p', '#attributes' => ['class' => ['order-history-note']], '#value' => $this->t('¿Compraste como invitado? Consulta tu pedido desde el enlace privado de tu correo.')];
    foreach ($storage->loadMultiple($ids) as $order) {
      // Comprobar también la propiedad después de cargar; nunca incluir ajenos.
      if ((int) $order->getCustomerId() !== $uid) continue;
      $card = ['#type' => 'container', '#attributes' => ['class' => ['order-history-card']]];
      $card['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => $this->t('Pedido @number', ['@number' => $order->getOrderNumber()])];
      $card['date'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Realizado el @date', ['@date' => \Drupal::service('date.formatter')->format($order->getPlacedTime() ?: $order->getCreatedTime(), 'custom', 'd/m/Y', 'America/Lima')])];
      $items = [];
      foreach ($order->getItems() as $item) $items[] = ['#plain_text' => (str_contains($item->getQuantity(), '.') ? rtrim(rtrim($item->getQuantity(), '0'), '.') : $item->getQuantity()) . ' × ' . $item->getTitle()];
      $card['items'] = ['#type' => 'container', '#attributes' => ['class' => ['order-history-products']], 'list' => ['#theme' => 'item_list', '#items' => $items]];
      $total = $order->getTotalPrice();
      $card['total'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Total: @total', ['@total' => \Drupal::service('commerce_price.currency_formatter')->format($total->getNumber(), $total->getCurrencyCode())])];
      $card['progress'] = OrderProgress::build($order);
      $card['actions'] = ['#type' => 'container', '#attributes' => ['class' => ['order-confirmation-actions']],
        'detail' => ['#type' => 'link', '#title' => $this->t('Abrir resumen completo'), '#url' => Url::fromRoute('entity.commerce_order.user_view', ['user' => $uid, 'commerce_order' => $order->id()]), '#attributes' => ['class' => ['text-link']]],
        'pdf' => ['#type' => 'link', '#title' => $this->t('Ver comprobante PDF'), '#url' => Url::fromRoute('vet_api.receipt_pdf', ['commerce_order' => $order->id()]), '#attributes' => ['class' => ['button', 'button-small'], 'target' => '_blank', 'rel' => 'noopener']],
      ];
      $card['items']['#access'] = count($order->getItems()) > 1;
      $state = $order->getState()->getId();
      $firstItem = $order->getItems()[0] ?? NULL;
      $variation = $firstItem?->getPurchasedEntity();
      $product = $variation && method_exists($variation, 'getProduct') ? $variation->getProduct() : NULL;
      $photo = $product && $product->access('view') && $product->hasField('field_photo') ? $product->get('field_photo')->first() : NULL;
      $uri = $photo?->entity?->getFileUri();
      $thumbnail = $uri ? ['#theme' => 'image', '#uri' => $uri, '#alt' => '', '#width' => 88, '#height' => 88, '#attributes' => ['loading' => 'lazy']] : ['#type' => 'html_tag', '#tag' => 'span', '#value' => 'BALTO'];
      $summary = ['#type' => 'html_tag', '#tag' => 'summary', '#attributes' => ['class' => ['order-row-summary']],
        'thumbnail' => ['#type' => 'container', '#attributes' => ['class' => ['order-row-image']], 'image' => $thumbnail],
        'identity' => ['#type' => 'container', '#attributes' => ['class' => ['order-row-identity']], 'title' => $card['title'], 'date' => $card['date'], 'product' => ['#type' => 'html_tag', '#tag' => 'p', '#attributes' => ['class' => ['order-row-product']], '#value' => $firstItem ? \Drupal\Component\Utility\Html::escape($firstItem->getTitle()) : $this->t('Compra en BALTO')], 'count' => ['#type' => 'html_tag', '#tag' => 'span', '#attributes' => ['class' => ['order-row-count']], '#value' => $this->formatPlural(count($order->getItems()), '1 producto', '@count productos')]],
        'status' => ['#type' => 'html_tag', '#tag' => 'span', '#attributes' => ['class' => ['order-row-status']], '#value' => $this->t(OrderProgress::STEPS[$state] ?? ($state === 'canceled' ? 'Cancelado' : 'Pendiente'))],
        'total' => $card['total'],
        'toggle' => ['#type' => 'html_tag', '#tag' => 'span', '#attributes' => ['class' => ['order-row-toggle']], 'closed' => ['#type' => 'html_tag', '#tag' => 'span', '#attributes' => ['class' => ['order-toggle-closed']], '#value' => $this->t('Ver detalle')], 'opened' => ['#type' => 'html_tag', '#tag' => 'span', '#attributes' => ['class' => ['order-toggle-open']], '#value' => $this->t('Ocultar detalle')]],
      ];
      $build['order_' . $order->id()] = ['#type' => 'html_tag', '#tag' => 'details', '#attributes' => ['class' => ['order-history-row']],
        'summary' => $summary,
        'content' => ['#type' => 'container', '#attributes' => ['class' => ['order-row-content']], 'items' => $card['items'], 'progress' => $card['progress'], 'actions' => $card['actions']],
      ];
    }
    if (!$ids) $build['empty'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Todavía no tienes pedidos registrados con esta cuenta.')];
    $build['pager'] = ['#type' => 'pager'];
    $build['shop'] = ['#type' => 'link', '#title' => $this->t('Ir a la tienda'), '#url' => Url::fromRoute('vet_api.catalog'), '#attributes' => ['class' => ['text-link']]];
    return $build;
  }
}
