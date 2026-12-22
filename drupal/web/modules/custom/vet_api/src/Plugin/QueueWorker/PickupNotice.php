<?php

declare(strict_types=1);

namespace Drupal\vet_api\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/** Reintentos persistentes; no enviar correos dentro de una transacción de compra. */
#[QueueWorker(id: 'vet_pickup_notice', title: new TranslatableMarkup('BALTO: avisos de recojo'), cron: ['time' => 15])]
final class PickupNotice extends QueueWorkerBase {
  public function processItem($data): void {
    $lock = \Drupal::lock(); $key = 'balto.pickup.notice.' . (int) ($data['order_id'] ?? 0);
    if (!$lock->acquire($key, 60)) throw new SuspendQueueException('Otro proceso está enviando este aviso.');
    try {
      $order = \Drupal::entityTypeManager()->getStorage('commerce_order')->loadUnchanged($data['order_id'] ?? 0);
      if (!$order) return;
      $notice = (array) $order->getData('balto_ready_notice');
      if (($notice['key'] ?? '') !== ($data['key'] ?? '') || in_array($notice['status'] ?? '', ['sent', 'failed', 'skipped'], TRUE)) return;
      if ($order->getState()->getId() !== 'ready') {
        $notice['status'] = 'skipped'; $order->setData('balto_ready_notice', $notice); $order->save(); return;
      }
      $notice['attempts'] = ($notice['attempts'] ?? 0) + 1;
      $notice['last_attempt'] = time();
      $success = FALSE;
      if (filter_var($order->getEmail(), FILTER_VALIDATE_EMAIL)) {
        try {
          $business = \Drupal::service('vet_api.business')->getBusiness();
          $params = [
            'subject' => 'Tu pedido #' . $order->getOrderNumber() . ' está listo para recoger | BALTO',
            'body' => 'Hola, tu pedido #' . $order->getOrderNumber() . " ya está listo para recoger en BALTO.\n\n"
              . 'Dirección: ' . ($business['addresses'][0] ?? 'Coordina la sede con BALTO') . "\n"
              . 'Horario: ' . ($business['consultation_schedule'] ?? 'Consulta nuestro horario') . "\n"
              . 'WhatsApp: ' . ($business['whatsapp'] ?? '') . "\n\n"
              . ($order->isPaid() ? 'Tu pago está registrado.' : 'El pago sigue pendiente. Paga al recoger o coordina con el establecimiento.') . "\n"
              . 'Puedes consultar el estado y el comprobante en Mi cuenta → Mis pedidos si compraste con tu cuenta.',
          ];
          $result = \Drupal::service('plugin.manager.mail')->mail('vet_api', 'pickup_ready', $order->getEmail(), $order->language()->getId(), $params);
          $success = !empty($result['result']);
        }
        catch (\Throwable) { $success = FALSE; }
      }
      $notice['status'] = $success ? 'sent' : ($notice['attempts'] >= 3 ? 'failed' : 'queued');
      if ($success) $notice['sent_at'] = time();
      $order->setData('balto_ready_notice', $notice); $order->save();
      if (!$success) {
        \Drupal::logger('vet_api')->warning('Aviso de recojo del pedido @id no aceptado por el correo (intento @attempt).', ['@id' => $order->id(), '@attempt' => $notice['attempts']]);
        if ($notice['status'] === 'queued') throw new SuspendQueueException('El correo no respondió; se reintentará en el siguiente ciclo.');
      }
    }
    finally { $lock->release($key); }
  }
}
