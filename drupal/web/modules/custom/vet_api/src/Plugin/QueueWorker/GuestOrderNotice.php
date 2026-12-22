<?php

declare(strict_types=1);

namespace Drupal\vet_api\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\StringTranslation\TranslatableMarkup;

#[QueueWorker(id: 'vet_guest_order_notice', title: new TranslatableMarkup('BALTO: enlaces privados de pedidos'), cron: ['time' => 15])]
final class GuestOrderNotice extends QueueWorkerBase {
  public function processItem($data): void {
    $lock = \Drupal::lock(); $key = 'balto.guest.notice.' . (int) ($data['order_id'] ?? 0);
    if (!$lock->acquire($key, 60)) throw new SuspendQueueException('Otro proceso atiende este aviso.');
    try {
      $order = \Drupal::entityTypeManager()->getStorage('commerce_order')->loadUnchanged($data['order_id'] ?? 0);
      if (!$order || (int) $order->getCustomerId() !== 0 || $order->getState()->getId() === 'draft') return;
      $notice = (array) $order->getData('balto_guest_notice');
      if (($notice['key'] ?? '') !== ($data['key'] ?? '') || in_array($notice['status'] ?? '', ['sent', 'failed'], TRUE)) return;
      $notice['attempts'] = ($notice['attempts'] ?? 0) + 1;
      $sent = FALSE;
      if (filter_var($order->getEmail(), FILTER_VALIDATE_EMAIL)) {
        try {
          $test = in_array($order->get('payment_gateway')->target_id, ['mercado_pago_test', 'pago_simulado'], TRUE);
          $params = [
            'subject' => 'Tu pedido #' . $order->getOrderNumber() . ' y su seguimiento | BALTO',
            'body' => 'Hola, recibimos tu pedido #' . $order->getOrderNumber() . " en BALTO.\n\n"
              . "Abre este enlace privado para consultar su estado y ver el comprobante PDF, incluso si cerraste la ventana donde compraste:\n" . $data['url'] . "\n\n"
              . 'El enlace es personal: no lo compartas. Vence 90 días después de su generación.'
              . ($test ? "\nPedido de prueba: no se realizó ningún cobro real." : ''),
          ];
          $result = \Drupal::service('plugin.manager.mail')->mail('vet_api', 'guest_order', $order->getEmail(), $order->language()->getId(), $params);
          $sent = !empty($result['result']);
        }
        catch (\Throwable) { $sent = FALSE; }
      }
      $notice['status'] = $sent ? 'sent' : ($notice['attempts'] >= 3 ? 'failed' : 'queued');
      if ($sent) $notice['sent_at'] = time();
      $order->setData('balto_guest_notice', $notice); $order->save();
      if (!$sent && $notice['status'] === 'queued') throw new SuspendQueueException('Se reintentará el correo en el siguiente ciclo.');
      if (!$sent) \Drupal::logger('vet_api')->warning('No se pudo enviar el enlace privado del pedido @id tras tres intentos.', ['@id' => $order->id()]);
    }
    finally { $lock->release($key); }
  }
}
