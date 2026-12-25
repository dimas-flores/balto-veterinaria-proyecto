<?php

declare(strict_types=1);

namespace Drupal\vet_api\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\vet_api\Controller\ReceiptController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * El cliente sube la captura de su pago con Yape para que BALTO la revise.
 *
 * La captura no confirma el pago: el dueño la compara con su Yape y recién
 * entonces registra el pago. Se guarda en la carpeta privada, fuera de la web.
 */
final class YapeReceiptForm extends FormBase {

  private const MAX_BYTES = 5 * 1024 * 1024;
  private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
  private const DIR = 'private://yape';

  public function getFormId(): string { return 'vet_api_yape_receipt'; }

  /** Mismo acceso que el comprobante, y solo para pedidos con Yape aún sin pagar. */
  public function access(OrderInterface $commerce_order, AccountInterface $account) {
    $base = \Drupal::classResolver(ReceiptController::class)->access($commerce_order, $account);
    $open = $commerce_order->get('payment_gateway')->target_id === 'yape_coordinado'
      && !$commerce_order->isPaid()
      && $commerce_order->getState()->getId() !== 'canceled';
    return $base->andIf(AccessResult::allowedIf($open))->setCacheMaxAge(0);
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?OrderInterface $commerce_order = NULL): array {
    $form_state->set('order_id', $commerce_order->id());
    $total = $commerce_order->getTotalPrice();
    $amount = \Drupal::service('commerce_price.currency_formatter')->format($total->getNumber(), $total->getCurrencyCode());
    $form['#attributes']['class'][] = 'yape-receipt-form';
    $form['intro'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Pedido @number · Total @total. Sube la captura de tu pago con Yape. BALTO la revisará y confirmará tu pedido cuando vea el dinero en su Yape.', ['@number' => $commerce_order->getOrderNumber(), '@total' => $amount])];
    $previous = (array) $commerce_order->getData('balto_yape_capture');
    if (!empty($previous['time'])) {
      $form['previous'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Ya enviaste una captura el @date. Si subes otra, reemplazará a la anterior.', ['@date' => \Drupal::service('date.formatter')->format((int) $previous['time'], 'custom', 'd/m/Y H:i')])];
    }
    $form['captura'] = [
      '#type' => 'file',
      '#title' => $this->t('Captura del pago'),
      '#description' => $this->t('Imagen JPG, PNG o WebP de hasta 5 MB.'),
      '#attributes' => ['accept' => 'image/jpeg,image/png,image/webp'],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Enviar captura'), '#button_type' => 'primary'];
    $form['back'] = ['#type' => 'link', '#title' => $this->t('← Volver a mi pedido'), '#url' => \Drupal\Core\Url::fromRoute('commerce_checkout.form', ['commerce_order' => $commerce_order->id(), 'step' => 'complete']), '#attributes' => ['class' => ['text-link']], '#weight' => 100];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $flood = \Drupal::flood();
    if (!$flood->isAllowed('vet_api.yape_receipt', 10, 3600)) {
      $form_state->setErrorByName('captura', $this->t('Enviaste demasiadas capturas. Inténtalo más tarde o escríbenos por WhatsApp.'));
      return;
    }
    $upload = $this->getRequest()->files->get('files', [])['captura'] ?? NULL;
    if (!$upload || !$upload->isValid()) {
      $form_state->setErrorByName('captura', $this->t('Elige la imagen de tu pago para enviarla.'));
      return;
    }
    if ($upload->getSize() > self::MAX_BYTES) {
      $form_state->setErrorByName('captura', $this->t('La imagen pesa más de 5 MB.'));
      return;
    }
    $info = @getimagesize($upload->getPathname());
    if (!$info || !isset(self::TYPES[$info[2]])) {
      $form_state->setErrorByName('captura', $this->t('El archivo debe ser una imagen JPG, PNG o WebP.'));
      return;
    }
    $form_state->set('upload', $upload);
    $form_state->set('ext', self::TYPES[$info[2]]);
    $form_state->set('mime', $info['mime']);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    \Drupal::flood()->register('vet_api.yape_receipt', 3600);
    $order = Order::load($form_state->get('order_id'));
    $file_system = \Drupal::service('file_system');
    $dir = self::DIR;
    $file_system->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $name = $order->id() . '-' . bin2hex(random_bytes(8)) . '.' . $form_state->get('ext');
    $form_state->get('upload')->move($file_system->realpath($dir), $name);
    $previous = (array) $order->getData('balto_yape_capture');
    $order->setData('balto_yape_capture', ['uri' => $dir . '/' . $name, 'mime' => $form_state->get('mime'), 'time' => \Drupal::time()->getRequestTime(), 'status' => 'pendiente']);
    $order->save();
    if (!empty($previous['uri']) && is_file($previous['uri'])) {
      $file_system->delete($previous['uri']);
    }
    $this->messenger()->addStatus($this->t('Recibimos tu captura. BALTO revisará el pago y confirmará tu pedido.'));
    $form_state->setRedirect('commerce_checkout.form', ['commerce_order' => $order->id(), 'step' => 'complete']);
  }

  /** Solo para quien gestiona pedidos: muestra la captura guardada. */
  public function image(OrderInterface $commerce_order): BinaryFileResponse {
    $capture = (array) $commerce_order->getData('balto_yape_capture');
    if (empty($capture['uri']) || !is_file($capture['uri'])) {
      throw new NotFoundHttpException();
    }
    return new BinaryFileResponse(\Drupal::service('file_system')->realpath($capture['uri']), 200, [
      'Content-Type' => $capture['mime'] ?? 'image/jpeg',
      'Cache-Control' => 'private, no-store',
      'X-Content-Type-Options' => 'nosniff',
    ]);
  }

}
