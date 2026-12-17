<?php

declare(strict_types=1);

namespace Drupal\vet_api\Plugin\Commerce\PaymentGateway;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_payment\Attribute\CommercePaymentGateway;
use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\Manual;
use Drupal\commerce_payment\PluginForm\ManualPaymentAddForm;
use Drupal\commerce_payment\PluginForm\PaymentReceiveForm;

/** Pago de demostración: solo un registro local, sin proveedor ni tarjetas. */
#[CommercePaymentGateway(
  id: 'vet_simulated_declined',
  label: new TranslatableMarkup('Pago rechazado de demostración BALTO'),
  display_label: new TranslatableMarkup('Demostración: pago rechazado — sin cobro real'),
  modes: ['n/a' => new TranslatableMarkup('Demostración local')],
  forms: ['add-payment' => ManualPaymentAddForm::class, 'receive-payment' => PaymentReceiveForm::class],
  payment_type: 'payment_manual',
  requires_billing_information: FALSE,
)]
final class SimulatedDeclined extends Manual {

  public function createPayment(PaymentInterface $payment, $received = FALSE) {
    throw new \Drupal\commerce_payment\Exception\DeclineException('Rechazo simulado para la demostración. No se realizó ningún cobro. Selecciona el pago de demostración aprobado para continuar.');
  }

}
