<?php
/** Pruebas sin red, sin cobros y sin modificar pedidos. */
namespace Drupal\commerce_payment\PluginForm { class PaymentOffsiteForm {} }
namespace Drupal\Core\Form { interface FormStateInterface {} }
namespace Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane {
  class CheckoutPaneBase {
    public $order;
    public function t($text, $args = []) { return strtr($text, $args); }
  }
}
namespace Drupal\Core { class Url {
  public static function fromRoute(...$args) { return $args; }
  public static function fromUri(...$args) { return $args; }
} }
namespace Drupal\commerce_order\Entity { interface OrderInterface {} }
namespace {
function t($text, $args = []) { return strtr($text,$args); }
class Drupal {
  public static bool $example = false;
  public static function currentUser() { return new class {
    public function isAuthenticated() { return false; }
  }; }
  public static function service($name) {
    return new class {
      public function getBusiness() { return ['whatsapp'=>'999999999', 'catalog_is_example'=>Drupal::$example]; }
      public function format($number, $currency) { return "S/ $number"; }
    };
  }
}
require __DIR__.'/../drupal/web/modules/custom/balto_payments/src/PluginForm/MercadoPagoLiveForm.php';
require __DIR__.'/../drupal/web/modules/custom/vet_api/src/Service/OrderProgress.php';
require __DIR__.'/../drupal/web/modules/custom/vet_api/src/Plugin/Commerce/CheckoutPane/OrderConfirmation.php';
function check($value, $message) { if (!$value) throw new \RuntimeException($message); echo "OK: $message\n"; }
class Price {
  public function __construct(private $amount, private $currency='PEN') {}
  public function getNumber() { return $this->amount; }
  public function getCurrencyCode() { return $this->currency; }
}
class Item {
  public function __construct(private $quantity, private $price) {}
  public function getQuantity() { return $this->quantity; }
  public function getUnitPrice() { return $this->price; }
  public function getTotalPrice() { return new Price('6.00'); }
  public function getPurchasedEntity() { return null; }
  public function getTitle() { return 'Producto de prueba'; }
  public function id() { return 1; }
}
class Order implements \Drupal\commerce_order\Entity\OrderInterface {
  public bool $paid=false;
  public bool $cancelled=false;
  public string $state='validation';
  public string $gateway='yape_coordinado';
  public array $sunat=[];
  public function __construct(public array $items) {}
  public function getItems() { return $this->items; }
  public function get($name) { return (object)['target_id'=>$this->gateway, 'entity'=>null]; }
  public function getState() { return new class($this->cancelled, $this->state) {
    public function __construct(private bool $cancelled, private string $state) {}
    public function getId() { return $this->cancelled ? 'canceled' : $this->state; }
  }; }
  public function getOrderNumber() { return '36'; }
  public function getPlacedTime() { return 1700000000; }
  public function getTotalPrice() { return new Price('6.00'); }
  public function isPaid() { return $this->paid; }
  public function getData($name) { return $name === 'balto_sunat' ? $this->sunat : []; }
  public function id() { return 55; }
}
$form=new \Drupal\balto_payments\PluginForm\MercadoPagoLiveForm();
$method=new \ReflectionMethod($form, 'items');
foreach ([
  [new Item(2,new Price('3.00')),6.00,1],
  [new Item(2,new Price('3.00')),8.50,2],
  [new Item(2,new Price('3.00')),5.00,1],
  [new Item(0.5,new Price('3.00')),1.50,1],
  [new Item(2,null),6.00,1],
  [new Item(2,new Price('3.00','USD')),6.00,1],
] as [$item,$total,$count]) {
  $items=$method->invoke($form,new Order([$item]),$total);
  $sum=array_sum(array_map(fn($i)=>$i['quantity']*$i['unit_price'],$items));
  check(count($items)===$count && abs($sum-$total)<0.001,'Mercado Pago conserva el total con detalle, ajustes o respaldo');
}
$pane=new \Drupal\vet_api\Plugin\Commerce\CheckoutPane\OrderConfirmation();
$pane->order=new Order([new Item(2,new Price('3.00'))]);
$state=new class implements \Drupal\Core\Form\FormStateInterface {};
$complete=[];
$build=$pane->buildPaneForm([],$state,$complete);
check(isset($build['details']['yape_qr']),'Yape pendiente muestra QR');
check(is_file(__DIR__.'/../drupal/web'.$build['details']['yape_qr']['img']['#attributes']['src']),'La imagen QR existe');
$pane->order->paid=true;
$build=$pane->buildPaneForm([],$state,$complete);
check(!isset($build['details']['yape_qr']) && str_contains($build['details']['instructions']['#value'],'No vuelvas a pagar'),'Pedido pagado oculta QR y evita solicitar otro pago');
$pane->order->paid=false;
$pane->order->cancelled=true;
$build=$pane->buildPaneForm([],$state,$complete);
check(!isset($build['details']['yape_qr']),'Pedido cancelado no muestra QR');
$pane->order->cancelled=false;
Drupal::$example=true;
$build=$pane->buildPaneForm([],$state,$complete);
check(!isset($build['details']['yape_qr']) && str_contains($build['details']['instructions']['#value'],'antes de pagar'),'Catálogo de ejemplo pide coordinar el importe');
Drupal::$example=false;
$pane->order->gateway='mercado_pago_test';
$pane->order->paid=true;
$pane->order->sunat=['documento'=>'B001-00000045','estado'=>'aceptada'];
$build=$pane->buildPaneForm([],$state,$complete);
check(str_contains($build['summary']['main']['status']['#value'],'confirmado con Mercado Pago'), 'Mercado Pago de prueba muestra su confirmación específica');
check($build['document']['number']['#value']==='B001-00000045' && str_contains($build['document']['status']['#value'],'Aceptada por SUNAT beta'), 'La boleta aceptada aparece directamente en la confirmación');
check($build['document']['pdf']['#url'][0]==='vet_api.receipt_pdf' && $build['document']['pdf']['#url'][1]['commerce_order']===55, 'Mercado Pago de prueba permite descargar el PDF del pedido autorizado');
check(str_contains($build['document']['notice']['#value'],'sin validez tributaria') && !isset($build['details']['yape_qr']), 'La boleta de prueba conserva el aviso y no solicita Yape');
check(isset($build['navigation']['shop']) && !isset($build['navigation']['order']), 'Un invitado puede seguir comprando sin ofrecer un historial inaccesible');
$pane->order->paid=false;
$pane->order->sunat=['estado'=>'no_enviada'];
$build=$pane->buildPaneForm([],$state,$complete);
check(str_contains($build['summary']['main']['status']['#value'],'todavía no confirmó') && str_contains($build['document']['status']['#value'],'No enviada'), 'Pago pendiente y boleta no enviada no se muestran como aprobados');
$pane->order->cancelled=true;
$build=$pane->buildPaneForm([],$state,$complete);
check(str_contains($build['summary']['main']['title']['#value'],'cancelado') && !isset($build['details']['whatsapp']) && isset($build['document']['pdf']), 'Un pedido cancelado conserva su documento sin pedir un nuevo pago');
$pane->order->cancelled=false;
$pane->order->paid=true;
foreach (['validation'=>'Recibimos', 'fulfillment'=>'preparando', 'ready'=>'listo para recoger', 'completed'=>'fue entregado'] as $stateId=>$headline) {
  $pane->order->state=$stateId;
  $build=$pane->buildPaneForm([],$state,$complete);
  check(str_contains($build['summary']['main']['title']['#value'],$headline), 'El título refleja el estado '.$stateId);
}
check(!isset($build['details']['pickup']) && $build['details']['whatsapp']['#title']==='Ayuda con este pedido', 'Un pedido entregado ofrece ayuda en lugar de coordinar un nuevo recojo');
check(isset($build['summary']['total']['amount']) && isset($build['document']['pdf']), 'La confirmación conserva el total y el acceso al comprobante');

}
