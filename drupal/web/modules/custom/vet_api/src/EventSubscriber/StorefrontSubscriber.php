<?php

declare(strict_types=1);

namespace Drupal\vet_api\EventSubscriber;

use Drupal\commerce_payment\Event\FilterPaymentOptionsEvent;
use Drupal\commerce_payment\Event\PaymentEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Checkout entry recovery and a useful default for new purchases. */
final class StorefrontSubscriber implements EventSubscriberInterface {

  public static function getSubscribedEvents(): array {
    return [
      KernelEvents::REQUEST => ['checkoutEntry', 31],
      PaymentEvents::FILTER_PAYMENT_OPTIONS => ['orderOptions', -100],
    ];
  }

  public function checkoutEntry(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$event->isMainRequest() || !$request->isMethod('GET') || $request->getPathInfo() !== '/checkout') {
      return;
    }
    // Commerce's normal redirect handles non-empty carts and preserves ownership.
    foreach (\Drupal::service('commerce_cart.cart_provider')->getCarts() as $cart) {
      if ($cart->hasItems()) return;
    }
    \Drupal::messenger()->addStatus(t('Tu carrito está vacío. Agrega un producto para continuar.'));
    $response = new RedirectResponse(\Drupal\Core\Url::fromRoute('commerce_cart.page')->toString());
    $response->headers->set('Cache-Control', 'private, no-store');
    $event->setResponse($response);
  }

  public function orderOptions(FilterPaymentOptionsEvent $event): void {
    $options = $event->getPaymentOptions();
    $gateways = \Drupal::entityTypeManager()->getStorage('commerce_payment_gateway')->loadMultiple();
    $rank = static function ($option) use ($gateways): int {
      $id = $option->getPaymentGatewayId();
      return match ($id) {
        'pagar_al_recoger' => 0,
        'yape_coordinado' => 1,
        default => ($gateways[$id] ?? NULL)?->getPlugin()->getMode() === 'test' ? 20 : 10,
      };
    };
    // Stable sorting retains the configured order within each group. Commerce
    // still honors an explicit previous choice; no pending payment is changed.
    uasort($options, static fn ($a, $b): int => $rank($a) <=> $rank($b));
    $event->setPaymentOptions($options);
  }

}
