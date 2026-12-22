<?php

declare(strict_types=1);

namespace Drupal\vet_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\FormState;
use Drupal\commerce_order\Entity\OrderInterface;

/** Vista administrativa de solo lectura con la presentación de la tienda. */
final class OrderPreviewController extends ControllerBase {
  public function preview(OrderInterface $commerce_order): array {
    if ($commerce_order->getState()->getId() === 'draft') throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    // Construir únicamente el panel final; no ejecutar pasos ni pagos del checkout.
    $flow = \Drupal::service('commerce_checkout.checkout_order_manager')->getCheckoutFlow($commerce_order)->getPlugin();
    $complete=[]; $state=new FormState();
    $pane=$flow->getPane('vet_order_confirmation')->buildPaneForm(['#type'=>'container'], $state, $complete);
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['order-preview-page']],
      '#cache'=>['max-age'=>0],
      'notice'=>['#type'=>'html_tag','#tag'=>'p','#value'=>$this->t('Vista previa del cliente · Solo visible para administración'), '#attributes' => ['class' => ['order-preview-note']]],
      'confirmation'=>$pane,
    ];
  }
}
