<?php

declare(strict_types=1);

namespace Drupal\balto_sunat\Service;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\SaleDetail;
use Greenter\See;
use Greenter\Ws\Services\SunatEndpoints;

/**
 * Boleta electrónica de PRUEBA enviada al ambiente beta de SUNAT.
 *
 * Usa el RUC y la clave SOL públicos de pruebas de SUNAT y un certificado de
 * ejemplo: no emite comprobantes reales ni tiene validez tributaria.
 */
final class BoletaPrueba {

  private const SERIE = 'B001';
  private const IGV = 1.18;

  public function __construct(
    private readonly ModuleExtensionList $modules,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  public function habilitado(): bool {
    return getenv('BALTO_SUNAT_ENABLED') !== '0' && class_exists(See::class) && extension_loaded('soap');
  }

  /** Envía la boleta y guarda el resultado en el pedido. No lanza excepciones. */
  public function emitir(OrderInterface $order): ?array {
    if (!$this->habilitado()) {
      return NULL;
    }
    $logger = $this->loggerFactory->get('balto_sunat');
    $timeout = ini_get('default_socket_timeout');
    try {
      ini_set('default_socket_timeout', '8');
      $invoice = $this->construir($order);
      $see = $this->cliente();
      $res = $see->send($invoice);
      $xml = (string) $see->getLastXml();
      $resultado = [
        'documento' => $invoice->getSerie() . '-' . str_pad($invoice->getCorrelativo(), 8, '0', STR_PAD_LEFT),
        'ambiente' => 'SUNAT beta (pruebas)',
        'fecha_envio' => time(),
        'hash' => preg_match('~<ds:DigestValue>([^<]+)</ds:DigestValue>~', $xml, $m) ? $m[1] : '',
        'total' => number_format((float) $invoice->getMtoImpVenta(), 2, '.', ''),
      ];
      if ($res->isSuccess()) {
        $cdr = $res->getCdrResponse();
        $resultado += [
          'estado' => ((string) $cdr->getCode() === '0') ? 'aceptada' : 'observada',
          'codigo' => (string) $cdr->getCode(),
          'mensaje' => (string) $cdr->getDescription(),
        ];
      }
      else {
        $error = $res->getError();
        $resultado += [
          'estado' => 'rechazada',
          'codigo' => (string) $error->getCode(),
          'mensaje' => (string) $error->getMessage(),
        ];
      }
    }
    catch (\Throwable $e) {
      $logger->warning('No se pudo emitir la boleta de prueba del pedido @id: @msg', ['@id' => $order->id(), '@msg' => $e->getMessage()]);
      $resultado = [
        'documento' => '',
        'ambiente' => 'SUNAT beta (pruebas)',
        'fecha_envio' => time(),
        'estado' => 'no_enviada',
        'codigo' => '',
        'mensaje' => 'SUNAT beta no respondió; la compra no se afectó.',
        'hash' => '',
        'total' => '',
      ];
    }
    finally {
      ini_set('default_socket_timeout', (string) $timeout);
    }
    try {
      $order->setData('balto_sunat', $resultado);
      $order->save();
    }
    catch (\Throwable $e) {
      $logger->warning('No se pudo guardar la boleta del pedido @id: @msg', ['@id' => $order->id(), '@msg' => $e->getMessage()]);
    }
    return $resultado;
  }

  private function cliente(): See {
    $see = new See();
    $see->setService(SunatEndpoints::FE_BETA);
    $cert = file_get_contents($this->modules->getPath('balto_sunat') . '/resources/cert-prueba.pem');
    $see->setCertificate((string) $cert);
    // Credenciales públicas del ambiente de pruebas de SUNAT.
    $see->setClaveSOL('20123456789', 'MODDATOS', 'moddatos');
    $cache = sys_get_temp_dir() . '/greenter';
    @mkdir($cache, 0775, TRUE);
    $see->setCachePath($cache);
    return $see;
  }

  private function construir(OrderInterface $order): Invoice {
    $detalles = [];
    $gravadas = 0.0;
    $igv = 0.0;
    $total = 0.0;
    foreach ($order->getItems() as $item) {
      $cantidad = (float) $item->getQuantity();
      $importe = round((float) $item->getTotalPrice()->getNumber(), 2);
      if ($cantidad <= 0 || $importe <= 0) {
        continue;
      }
      $valor = round($importe / self::IGV, 2);
      $impuesto = round($importe - $valor, 2);
      $purchased = $item->getPurchasedEntity();
      $detalles[] = (new SaleDetail())
        ->setCodProducto($purchased && method_exists($purchased, 'getSku') ? (string) $purchased->getSku() : 'SIN-CODIGO')
        ->setUnidad('NIU')
        ->setCantidad($cantidad)
        ->setDescripcion(mb_substr((string) $item->getTitle(), 0, 250))
        ->setMtoBaseIgv($valor)
        ->setPorcentajeIgv(18.0)
        ->setIgv($impuesto)
        ->setTipAfeIgv('10')
        ->setTotalImpuestos($impuesto)
        ->setMtoValorVenta($valor)
        ->setMtoValorUnitario(round($valor / $cantidad, 6))
        ->setMtoPrecioUnitario(round($importe / $cantidad, 6));
      $gravadas += $valor;
      $igv += $impuesto;
      $total += $importe;
    }
    if (!$detalles) {
      throw new \RuntimeException('El pedido no tiene líneas con importe.');
    }
    $gravadas = round($gravadas, 2);
    $igv = round($igv, 2);
    $total = round($total, 2);
    $numero = $order->getOrderNumber() ?: (string) $order->id();
    $correlativo = ctype_digit($numero) ? ltrim($numero, '0') : (string) $order->id();
    $fecha = (new \DateTime('@' . ($order->getPlacedTime() ?: time())))->setTimezone(new \DateTimeZone('America/Lima'));

    return (new Invoice())
      ->setTipoOperacion('0101')
      ->setTipoDoc('03')
      ->setSerie(self::SERIE)
      ->setCorrelativo($correlativo ?: '1')
      ->setFechaEmision($fecha)
      ->setTipoMoneda('PEN')
      ->setCompany($this->empresa())
      ->setClient((new Client())->setTipoDoc('0')->setNumDoc('-')->setRznSocial('CLIENTES VARIOS'))
      ->setMtoOperGravadas($gravadas)
      ->setMtoIGV($igv)
      ->setTotalImpuestos($igv)
      ->setValorVenta($gravadas)
      ->setSubTotal($total)
      ->setMtoImpVenta($total)
      ->setDetails($detalles)
      ->setLegends([(new Legend())->setCode('1000')->setValue('SON ' . $this->enLetras($total))]);
  }

  private function empresa(): Company {
    return (new Company())
      ->setRuc('20123456789')
      ->setRazonSocial('BALTO VETERINARIA (PRUEBA)')
      ->setNombreComercial('BALTO')
      ->setAddress((new Address())
        ->setUbigueo('211101')
        ->setDepartamento('PUNO')
        ->setProvincia('SAN ROMAN')
        ->setDistrito('JULIACA')
        ->setUrbanizacion('-')
        ->setDireccion('JR. IGNACIO MIRANDA 220'));
  }

  /** Monto en letras para la leyenda 1000, p. ej. «SETENTA Y CINCO CON 90/100 SOLES». */
  public function enLetras(float $monto): string {
    $enteros = (int) floor($monto + 0.0001);
    $centavos = (int) round(($monto - $enteros) * 100);
    return $this->numero($enteros) . ' CON ' . str_pad((string) $centavos, 2, '0', STR_PAD_LEFT) . '/100 SOLES';
  }

  private function numero(int $n): string {
    if ($n === 0) {
      return 'CERO';
    }
    $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISEIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE', 'VEINTIUNO', 'VEINTIDOS', 'VEINTITRES', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISEIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    $decenas = [3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA'];
    $centenas = [1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS', 5 => 'QUINIENTOS', 6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS'];
    if ($n >= 1000000) {
      return (string) $n;
    }
    if ($n >= 1000) {
      $miles = intdiv($n, 1000);
      $resto = $n % 1000;
      return ($miles === 1 ? 'MIL' : $this->numero($miles) . ' MIL') . ($resto ? ' ' . $this->numero($resto) : '');
    }
    if ($n === 100) {
      return 'CIEN';
    }
    $texto = [];
    if ($n >= 100) {
      $texto[] = $centenas[intdiv($n, 100)];
      $n %= 100;
    }
    if ($n >= 30) {
      $d = $decenas[intdiv($n, 10)];
      $u = $n % 10;
      $texto[] = $u ? $d . ' Y ' . $unidades[$u] : $d;
    }
    elseif ($n > 0) {
      $texto[] = $unidades[$n];
    }
    return implode(' ', $texto);
  }

}
