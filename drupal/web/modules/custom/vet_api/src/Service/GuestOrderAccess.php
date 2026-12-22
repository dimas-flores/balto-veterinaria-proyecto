<?php

declare(strict_types=1);

namespace Drupal\vet_api\Service;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Url;
use Drupal\commerce_order\Entity\OrderInterface;
use Symfony\Component\HttpFoundation\Request;

/** Acceso de lectura a un pedido concreto, con vencimiento y sesión independiente. */
final class GuestOrderAccess {
  public const DAYS = 90;

  /** El token se entrega solo a la cola de correo; en el pedido se guarda su hash. */
  public static function issue(OrderInterface $order): array {
    $token = Crypt::randomBytesBase64(32);
    $key = bin2hex(random_bytes(16));
    $expires = time() + self::DAYS * 86400;
    $order->setData('balto_guest_access', ['hash' => hash('sha256', $token), 'expires' => $expires]);
    $order->setData('balto_guest_notice', ['key' => $key, 'status' => 'queued', 'attempts' => 0]);
    $url = Url::fromRoute('vet_api.guest_redeem', ['commerce_order' => $order->id(), 'token' => $token])->toString();
    $base = rtrim((string) \Drupal::config('vet_api.order_access')->get('public_url'), '/');
    if ($base === '') $base = \Drupal::request()->getSchemeAndHttpHost();
    if (!filter_var($base, FILTER_VALIDATE_URL) || !in_array(parse_url($base, PHP_URL_SCHEME), ['https', 'http'], TRUE)) throw new \RuntimeException('Falta la dirección pública de la tienda.');
    return ['order_id' => (int) $order->id(), 'key' => $key, 'url' => $base . $url];
  }

  public static function valid(OrderInterface $order, string $token): bool {
    $data = (array) $order->getData('balto_guest_access');
    return $order->getState()->getId() !== 'draft' && (int) $order->getCustomerId() === 0
      && preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1
      && (int) ($data['expires'] ?? 0) > time() && isset($data['hash'])
      && hash_equals((string) $data['hash'], hash('sha256', $token));
  }

  public static function tokenAccess(OrderInterface $commerce_order, string $token): AccessResult {
    return AccessResult::allowedIf(self::valid($commerce_order, $token))->setCacheMaxAge(0);
  }

  public static function hasGrant(OrderInterface $order, ?Request $request = NULL): bool {
    $request ??= \Drupal::request();
    if (!$request->hasSession() || (int) $order->getCustomerId() !== 0 || $order->getState()->getId() === 'draft') return FALSE;
    $grant = $request->getSession()->get('balto_guest_order_' . $order->id(), []);
    $data = (array) $order->getData('balto_guest_access');
    return !empty($grant['hash']) && !empty($data['hash']) && (int) ($grant['expires'] ?? 0) > time()
      && (int) ($data['expires'] ?? 0) > time() && hash_equals((string) $data['hash'], (string) $grant['hash']);
  }

  public static function sessionAccess(OrderInterface $commerce_order): AccessResult {
    return AccessResult::allowedIf(self::hasGrant($commerce_order))->setCacheMaxAge(0);
  }
}
