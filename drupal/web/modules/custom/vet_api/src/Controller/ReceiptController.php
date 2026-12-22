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
      || \Drupal\vet_api\Service\GuestOrderAccess::hasGrant($commerce_order)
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
    $method = ['pagar_al_recoger' => 'Pagar al recoger', 'yape_coordinado' => 'Yape coordinado', 'mercado_pago_test' => 'Mercado Pago (prueba)', 'mercado_pago_live' => 'Mercado Pago'][$gateway] ?? 'Demostración';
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

    $business = \Drupal::service('vet_api.business')->getBusiness();
    $address = Html::escape((string) ($business['addresses'][0] ?? 'Juliaca, Puno'));
    $phone = Html::escape((string) ($business['whatsapp'] ?? ''));
    $document = Html::escape((string) ($sunat['documento'] ?? ''));
    $preparation = Html::escape(\Drupal\vet_api\Service\OrderProgress::STEPS[$commerce_order->getState()->getId()] ?? (string) $commerce_order->getState()->getLabel());
    $logo_path = DRUPAL_ROOT . '/themes/custom/vet_theme/images/logo-balto.webp';
    $logo = is_readable($logo_path) ? '<img class="logo" alt="BALTO" src="data:image/webp;base64,' . base64_encode(file_get_contents($logo_path)) . '">' : '';
    $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><style>
      @page{margin:36px 38px} body{font-family:DejaVu Sans;font-size:11px;line-height:1.55;color:#243b2c;margin:0}
      table{width:100%;border-collapse:collapse} td{vertical-align:top} h1{font-size:25px;line-height:1.2;margin:0;color:#1f4d2b} h2{font-size:16px;margin:0 0 12px} p{margin:8px 0}
      .header{border-bottom:3px solid #1f4d2b;margin-bottom:24px}.header td{padding:0 0 18px}.logo{width:64px;height:64px;float:left;margin-right:14px}.brand{padding-top:6px}.sub{font-size:10px;color:#637669}.doc{text-align:right;width:40%}.doc strong{font-size:19px;color:#1f4d2b}.tag{font-size:9px;letter-spacing:1px;color:#637669}
      .aviso{background:#fbf4df;border:1px solid #dcc985;padding:12px 15px;margin:0 0 22px;font-size:10px;font-weight:bold}.meta{margin:0 0 24px;background:#f5f7f3}.meta td{width:50%;padding:14px 16px}.label{color:#637669;font-size:10px}.value{font-size:12px;font-weight:bold;margin:2px 0 12px}.products th{background:#1f4d2b;color:white;text-align:left;padding:11px 10px;font-size:10px}.products td{padding:13px 10px;border-bottom:1px solid #dce4d9}.products thead{display:table-header-group}.products tr{page-break-inside:avoid}.n{text-align:right;white-space:nowrap}.total{text-align:right;font-size:19px;font-weight:bold;margin:18px 0 28px}.sunat{background:#f5f7f3;border-left:3px solid #1f4d2b;padding:14px 16px;font-size:10px;overflow-wrap:break-word}.sunat h2{font-size:13px}.sunat p{margin:0}.footer{margin-top:28px;padding-top:14px;border-top:1px solid #dce4d9;color:#637669;font-size:9px}
    </style></head><body>
      <table class="header"><tr><td>' . $logo . '<div class="brand"><h1>BALTO.</h1><span class="sub">VETERINARIA · JULIACA, PUNO</span></div></td><td class="doc"><span class="tag">' . ($document ? 'BOLETA ELECTRÓNICA DE PRUEBA' : 'COMPROBANTE DE DEMOSTRACIÓN') . '</span><br><strong>' . ($document ?: 'DEMO-' . (int) $commerce_order->id()) . '</strong></td></tr></table>
      <div class="aviso">DOCUMENTO DE PRUEBA · SIN VALIDEZ TRIBUTARIA</div>
      <table class="meta"><tr><td><span class="label">PEDIDO</span><div class="value">#' . $number . '</div><span class="label">FECHA</span><div class="value">' . $date . '</div><span class="label">PREPARACIÓN</span><div class="value">' . $preparation . '</div></td><td><span class="label">MEDIO DE PAGO</span><div class="value">' . $method . '</div><span class="label">ESTADO DEL PAGO</span><div class="value">' . $state . '</div><span class="label">REFERENCIA INTERNA</span><div class="value">DEMO-' . (int) $commerce_order->id() . '</div></td></tr></table>
      <h2>Detalle de tu compra</h2><table class="products"><thead><tr><th>Producto</th><th class="n">Cant.</th><th class="n">Precio</th><th class="n">Importe</th></tr></thead><tbody>' . $rows . '</tbody></table>
      <div class="total">Total &nbsp; ' . $money($commerce_order->getTotalPrice()) . '</div>'
      . ($sunat_html ? '<div class="sunat"><h2>Resultado de SUNAT beta</h2>' . $sunat_html . '</div>' : '') . '
      <div class="footer"><strong>Retiro en BALTO</strong><br>' . $address . ($phone ? ' · WhatsApp ' . $phone : '') . '<p>Ejemplo académico. Este documento no es una boleta ni una factura con validez tributaria. La respuesta mostrada corresponde únicamente a SUNAT beta y no acredita por sí sola un pago real.</p></div>
    </body></html>';

    $options = new Options();
    $options->setIsRemoteEnabled(FALSE);
    $pdf = new Dompdf($options);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    return new Response($pdf->output(), 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => 'inline; filename="comprobante-balto-' . (int) $commerce_order->id() . '.pdf"',
      'Cache-Control' => 'private, no-store',
    ]);
  }

}
