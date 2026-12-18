<?php

declare(strict_types=1);

namespace Drupal\balto_sunat\EventSubscriber;

use Drupal\balto_sunat\Service\BoletaPrueba;
use Drupal\state_machine\Event\WorkflowTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Emite la boleta de prueba cuando se realiza un pedido. Nunca interrumpe la compra. */
final class OrderPlacedBoleta implements EventSubscriberInterface {

  public function __construct(private readonly BoletaPrueba $boleta) {}

  public static function getSubscribedEvents(): array {
    return ['commerce_order.place.post_transition' => 'onPlaced'];
  }

  public function onPlaced(WorkflowTransitionEvent $event): void {
    $order = $event->getEntity();
    if ($order->getData('balto_sunat')) {
      return;
    }
    $this->boleta->emitir($order);
  }

}
