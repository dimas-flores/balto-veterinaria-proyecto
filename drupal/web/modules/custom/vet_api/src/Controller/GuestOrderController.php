<?php

declare(strict_types=1);

namespace Drupal\vet_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\vet_api\Service\GuestOrderAccess;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class GuestOrderController extends ControllerBase {
  public function redeem(OrderInterface $commerce_order, string $token, Request $request): RedirectResponse {
    if (!GuestOrderAccess::valid($commerce_order, $token)) throw new AccessDeniedHttpException();
    $data = $commerce_order->getData('balto_guest_access');
    $request->getSession()->set('balto_guest_order_' . $commerce_order->id(), ['hash' => $data['hash'], 'expires' => $data['expires']]);
    // Eliminar el secreto de la dirección antes de mostrar enlaces o imágenes.
    return new RedirectResponse(Url::fromRoute('vet_api.guest_order', ['commerce_order' => $commerce_order->id()])->toString(), 303, [
      'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow',
    ]);
  }

  public function view(OrderInterface $commerce_order): array {
    if (!GuestOrderAccess::hasGrant($commerce_order)) throw new AccessDeniedHttpException();
    $flow = \Drupal::service('commerce_checkout.checkout_order_manager')->getCheckoutFlow($commerce_order)->getPlugin();
    $state = new FormState(); $complete=[];
    $pane = $flow->getPane('vet_order_confirmation')->buildPaneForm(['#type' => 'container'], $state, $complete);
    return ['#cache' => ['max-age' => 0], '#attached' => ['http_header' => [
      ['Cache-Control', 'private, no-store'], ['Referrer-Policy', 'no-referrer'], ['X-Robots-Tag', 'noindex, nofollow'],
    ]], 'confirmation' => $pane];
  }
}
