<?php

declare(strict_types=1);

namespace Drupal\vet_api\Controller;

use Dompdf\Dompdf;
use Dompdf\Options;
use Drupal\commerce_cart\CartSessionInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\HttpFoundation\Response;

/** Comprobante de demostración en PDF. No tiene validez tributaria. */
final class ReceiptController extends ControllerBase {

  /** Solo quien hizo el pedido (cuenta o sesión de invitado) o un administrador. */
  public function access(OrderInterface $commerce_order, AccountInterface $account) {
    $allowed = $account->hasPermission('administer commerce_order')
      || ($account->isAuthenticated() && (int) $commerce_order->getCustomerId() === (int) $account->id())
      || ($account->isAnonymous() && \Drupal::service('commerce_cart.cart_session')
        ->hasCartId($commerce_order->id(), CartSessionInterface::COMPLETED));
    return AccessResult::allowedIf($allowed && $commerce_order->getState()->getId() !== 'draft')->setCacheMaxAge(0);
  }

  public function download(OrderInterface $commerce_order): Response {
    $money = static fn($price) => $price ? 'S/ ' . number_format((float) $price->getNumber(), 2) : '';
    $rows = '';
    foreach ($commerce_order->getItems() as $item) {
      $rows .= '<tr><td>' . Html::escape((string) $item->getTitle()) . '</td><td class="n">' . (float) $item->getQuantity()
        . '</td><td class="n">' . $money($item->getUnitPrice()) . '</td><td class="n">' . $money($item->getTotalPrice()) . '</td></tr>';
    }
    $gateway = (string) $commerce_order->get('payment_gateway')->target_id;
    $method = ['pagar_al_recoger' => 'Pagar al recoger', 'yape_coordinado' => 'Yape coordinado', 'mercado_pago_test' => 'Tarjeta – Mercado Pago (prueba)'][$gateway] ?? 'Demostración';
    $state = match (TRUE) {
      $commerce_order->getState()->getId() === 'canceled' => 'Cancelado',
      $gateway === 'pago_simulado' => 'Demostración: pago ficticio',
      $commerce_order->isPaid() => $gateway === 'mercado_pago_test' ? 'Pago de prueba registrado' : 'Pago registrado',
      default => 'Pendiente de pago',
    };
    $date = \Drupal::service('date.formatter')->format($commerce_order->getPlacedTime() ?: $commerce_order->getCreatedTime(), 'custom', 'd/m/Y H:i', 'America/Lima');
    $number = Html::escape((string) ($commerce_order->getOrderNumber() ?: $commerce_order->id()));
    $sunat = (array) $commerce_order->getData('balto_sunat');
    $sunat_html = '';
    if (!empty($sunat['estado'])) {
      $etiquetas = ['aceptada' => 'Aceptada por SUNAT (ambiente de pruebas)', 'observada' => 'Aceptada con observaciones (ambiente de pruebas)', 'rechazada' => 'Rechazada por SUNAT (ambiente de pruebas)', 'no_enviada' => 'No enviada: el ambiente de pruebas de SUNAT no respondió'];
      $sunat_html = '<p><strong>Boleta electrónica de prueba:</strong> ' . Html::escape((string) ($sunat['documento'] ?? '')) . '<br><strong>Estado SUNAT beta:</strong> '
        . Html::escape($etiquetas[$sunat['estado']] ?? (string) $sunat['estado']) . (($sunat['codigo'] ?? '') !== '' ? ' · código ' . Html::escape((string) $sunat['codigo']) : '')
        . (!empty($sunat['mensaje']) ? '<br>' . Html::escape((string) $sunat['mensaje']) : '')
        . (!empty($sunat['hash']) ? '<br><strong>Hash:</strong> ' . Html::escape((string) $sunat['hash']) : '') . '</p>';
    }

    $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><style>
      body{font-family:DejaVu Sans;font-size:11px;color:#1f2d24;margin:0}
      h1{color:#1f4d2b;margin:0;font-size:24px} .sub{color:#667066;margin:0 0 14px}
      .aviso{border:2px solid #b3261e;color:#b3261e;padding:8px;text-align:center;font-weight:bold}
      table{width:100%;border-collapse:collapse;margin-top:14px} th{background:#1f4d2b;color:#fff;text-align:left;padding:6px}
      td{border-bottom:1px solid #dfe5df;padding:6px} .n{text-align:right;white-space:nowrap}
      .total{text-align:right;font-size:15px;font-weight:bold;margin-top:10px} .pie{margin-top:24px;color:#667066;font-size:9px}
    </style></head><body>
      <h1>BALTO Veterinaria</h1><p class="sub">Medicina para tu mascota · Juliaca, Puno</p>
      <div class="aviso">COMPROBANTE DE DEMOSTRACIÓN · SIN VALIDEZ TRIBUTARIA</div>
      <p><strong>Referencia:</strong> DEMO-' . (int) $commerce_order->id() . '<br><strong>Pedido:</strong> ' . $number
      . '<br><strong>Fecha:</strong> ' . $date . '<br><strong>Medio de pago:</strong> ' . $method . '<br><strong>Estado:</strong> ' . $state . '</p>' . $sunat_html . '
      <table><thead><tr><th>Producto</th><th class="n">Cant.</th><th class="n">Precio</th><th class="n">Importe</th></tr></thead><tbody>' . $rows . '</tbody></table>
      <p class="total">Total: ' . $money($commerce_order->getTotalPrice()) . '</p>
      <p class="pie">Ejemplo académico. ' . (empty($sunat['estado']) ? 'No es una boleta ni una factura electrónica emitida ante SUNAT' : 'La boleta se envió solo al ambiente de pruebas de SUNAT; no es un comprobante real') . ' y no acredita por sí solo un pago.</p>
    </body></html>';

    $options = new Options();
    $options->setIsRemoteEnabled(FALSE);
    $pdf = new Dompdf($options);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    return new Response($pdf->output(), 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => 'attachment; filename="comprobante-balto-' . (int) $commerce_order->id() . '.pdf"',
      'Cache-Control' => 'private, no-store',
    ]);
  }

}
