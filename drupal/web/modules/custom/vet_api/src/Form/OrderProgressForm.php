<?php

declare(strict_types=1);

namespace Drupal\vet_api\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\vet_api\Service\OrderProgress;

/** Cambios mediante POST, token CSRF, permiso de gestión y bloqueo por pedido. */
final class OrderProgressForm extends FormBase {
  public function getFormId(): string { return 'vet_order_progress'; }

  public function buildForm(array $form, FormStateInterface $form_state, ?OrderInterface $commerce_order = NULL): array {
    $form_state->set('order_id', $commerce_order->id());
    if (!$form_state->has('initial_state')) $form_state->set('initial_state', $commerce_order->getState()->getId());
    $form['#title'] = $this->t('Preparación del pedido @number', ['@number' => $commerce_order->getOrderNumber()]);
    $form['progress'] = OrderProgress::build($commerce_order);
    $options = [];
    foreach ($commerce_order->getState()->getTransitions() as $id => $transition) {
      if (in_array($id, ['prepare', 'ready', 'fulfill'], TRUE)) $options[$id] = $transition->getLabel();
    }
    $form['notice'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Al marcar «Listo para recoger», se pondrá en cola un aviso por correo al cliente. La entrega requiere que el pago esté registrado.')];
    $notice = (array) $commerce_order->getData('balto_ready_notice');
    if ($notice) {
      $labels = ['queued' => 'Aviso al cliente pendiente de envío', 'sent' => 'Aviso aceptado por el servicio de correo', 'failed' => 'No se pudo enviar el aviso. Coordina con el cliente por otro medio.', 'skipped' => 'Aviso omitido: el pedido ya no está listo para recoger'];
      $form['delivery'] = ['#type' => 'item', '#title' => $this->t('Aviso de recojo'), '#plain_text' => $labels[$notice['status'] ?? ''] ?? 'Pendiente'];
    }
    if ($options) {
      $form['transition'] = ['#type' => 'select', '#title' => $this->t('Siguiente paso'), '#options' => $options, '#required' => TRUE];
      $form['actions']['#type'] = 'actions';
      $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Actualizar estado'), '#button_type' => 'primary'];
    }
    elseif ($commerce_order->getState()->getId() === 'ready' && !$commerce_order->isPaid()) {
      $form['unpaid'] = ['#markup' => '<p>' . $this->t('Registra primero el pago recibido desde la pestaña Pagos del pedido. Después podrás confirmar la entrega.') . '</p>'];
    }
    if ((int) $commerce_order->getCustomerId() === 0 && $commerce_order->getState()->getId() !== 'draft') {
      $form['guest_access'] = ['#type' => 'details', '#title' => $this->t('Acceso del cliente invitado'), '#weight' => 30];
      $form['guest_access']['help'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Envía un enlace nuevo al correo del pedido. Reemplaza el enlace anterior y permite ver únicamente este pedido y su PDF durante 90 días.')];
      $form['guest_access']['send'] = ['#type' => 'submit', '#name' => 'send_guest_link', '#value' => $this->t('Enviar enlace privado al cliente'), '#submit' => ['::sendGuestLink'], '#limit_validation_errors' => []];
      $notice = (array) $commerce_order->getData('balto_guest_notice');
      $labels = ['queued' => 'Enlace pendiente de envío', 'sent' => 'Enlace aceptado por el servicio de correo', 'failed' => 'El correo falló. Puedes volver a enviarlo.'];
      if ($notice) $form['guest_access']['status'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t($labels[$notice['status'] ?? ''] ?? 'Sin envío registrado')];
    }
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $id = $form_state->get('order_id');
    $lock = \Drupal::lock(); $key = 'balto.pickup.' . $id;
    if (!$lock->acquire($key, 30)) { $this->messenger()->addError($this->t('Otra persona está actualizando este pedido. Recarga e inténtalo de nuevo.')); return; }
    try {
      $order = \Drupal::entityTypeManager()->getStorage('commerce_order')->loadUnchanged($id);
      if (!$order->access('update') || !$this->currentUser()->hasPermission('access commerce administration pages')) throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
      $transition = (string) $form_state->getValue('transition');
      $allowed = $order->getState()->getTransitions();
      if ($order->getState()->getId() !== $form_state->get('initial_state') || !in_array($transition, ['prepare', 'ready', 'fulfill'], TRUE) || !isset($allowed[$transition])) {
        $this->messenger()->addError($this->t('El pedido cambió o el siguiente paso no está permitido. Recarga la página.'));
        return;
      }
      $order->getState()->applyTransition($allowed[$transition]);
      $order->save();
      $this->messenger()->addStatus($this->t('Estado actualizado: @state.', ['@state' => $order->getState()->getLabel()]));
      $form_state->setRedirect('vet_api.order_progress', ['commerce_order' => $id]);
    }
    finally { $lock->release($key); }
  }

  public function sendGuestLink(array &$form, FormStateInterface $form_state): void {
    $id = $form_state->get('order_id'); $lock = \Drupal::lock(); $key = 'balto.pickup.' . $id;
    if (!$lock->acquire($key, 30)) { $this->messenger()->addError($this->t('El pedido está siendo actualizado. Inténtalo de nuevo.')); return; }
    try {
      $order = \Drupal::entityTypeManager()->getStorage('commerce_order')->loadUnchanged($id);
      if (!$order->access('update') || !$this->currentUser()->hasPermission('access commerce administration pages')) throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
      if ((int) $order->getCustomerId() !== 0 || $order->getState()->getId() === 'draft' || !filter_var($order->getEmail(), FILTER_VALIDATE_EMAIL)) {
        $this->messenger()->addError($this->t('El pedido no tiene un correo válido de invitado.')); return;
      }
      $transaction = \Drupal::database()->startTransaction();
      try {
        $payload = \Drupal\vet_api\Service\GuestOrderAccess::issue($order);
        $order->save();
        \Drupal::queue('vet_guest_order_notice')->createItem($payload);
      }
      catch (\Throwable $error) { $transaction->rollBack(); throw $error; }
      unset($transaction);
      $this->messenger()->addStatus($this->t('El enlace privado quedó en cola para el correo del cliente.'));
      $form_state->setRedirect('vet_api.order_progress', ['commerce_order' => $id]);
    }
    finally { $lock->release($key); }
  }

}
