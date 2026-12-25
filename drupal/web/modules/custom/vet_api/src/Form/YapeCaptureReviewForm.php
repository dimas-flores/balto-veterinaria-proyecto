<?php

declare(strict_types=1);

namespace Drupal\vet_api\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\ManualPaymentGatewayInterface;

/** El admin revisa la captura de Yape del cliente y la aprueba o rechaza. */
final class YapeCaptureReviewForm extends FormBase {

  public function getFormId(): string { return 'vet_api_yape_capture_review'; }

  public function buildForm(array $form, FormStateInterface $form_state, ?OrderInterface $order = NULL): array {
    $form_state->set('order_id', $order->id());
    $form['#attributes']['class'][] = 'yape-capture-review-actions';
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['approve'] = ['#type' => 'submit', '#value' => $this->t('Aprobar: el pago llegó a mi Yape'), '#button_type' => 'primary', '#name' => 'approve'];
    $form['actions']['reject'] = ['#type' => 'submit', '#value' => $this->t('Rechazar captura'), '#name' => 'reject'];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('review yape captures')) {
      return;
    }
    $lock = \Drupal::lock();
    $lock_name = 'vet_api.yape_review.' . $form_state->get('order_id');
    if (!$lock->acquire($lock_name)) {
      $this->messenger()->addError($this->t('El pedido se está actualizando. Inténtalo de nuevo.'));
      return;
    }
    try {
      $order = \Drupal::entityTypeManager()->getStorage('commerce_order')->loadUnchanged($form_state->get('order_id'));
      if (!$order || $order->isPaid() || $order->getState()->getId() === 'canceled') {
        $this->messenger()->addWarning($this->t('Este pedido ya está pagado o cancelado.'));
        return;
      }
      $capture = (array) $order->getData('balto_yape_capture');
      if ($form_state->getTriggeringElement()['#name'] === 'reject') {
        $capture['status'] = 'rechazada';
        $order->setData('balto_yape_capture', $capture)->save();
        $this->messenger()->addStatus($this->t('Captura rechazada. El cliente verá que debe revisar su pago y enviar otra.'));
        return;
      }
      $pending = \Drupal::entityTypeManager()->getStorage('commerce_payment')->loadByProperties([
        'order_id' => $order->id(), 'payment_gateway' => 'yape_coordinado', 'state' => 'pending',
      ]);
      $payment = count($pending) === 1 ? reset($pending) : NULL;
      $gateway = $payment?->getPaymentGateway()?->getPlugin();
      if (!$gateway instanceof ManualPaymentGatewayInterface) {
        $this->messenger()->addError($this->t('No se encontró el pago pendiente de Yape. Regístralo desde la pestaña Pagos.'));
        return;
      }
      $gateway->receivePayment($payment);
      $order = Order::load($order->id());
      $capture['status'] = 'aprobada';
      $order->setData('balto_yape_capture', $capture)->save();
      $this->messenger()->addStatus($this->t('Pago aprobado y registrado en el pedido.'));
    }
    finally {
      $lock->release($lock_name);
    }
  }

}
