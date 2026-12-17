<?php
/** Pruebas aisladas con dobles: no arrancan Drupal ni llaman al proveedor. */
namespace Drupal\commerce_order\Entity { interface OrderInterface {} }
namespace Drupal\commerce_payment\Exception { class PaymentGatewayException extends \RuntimeException {} }
namespace Drupal\commerce_payment\Plugin\Commerce\PaymentGateway { class OffsitePaymentGatewayBase { public $parentEntity; public $entityTypeManager; } }
namespace Drupal\commerce_price { class Price { public function __construct(private string $number, private string $currency) {} public function getNumber(){return $this->number;} public function getCurrencyCode(){return $this->currency;} public function equals($p){return $this->currency===$p->currency && (float)$this->number===(float)$p->number;} } }
namespace Drupal\Core\Site { class Settings { static function getHashSalt(){return 'unit-test-only';} } }
namespace Symfony\Component\HttpFoundation {
 class Bag {function __construct(private array $d){} function get($k,$default=NULL){return $this->d[$k]??$default;}}
 class Request {public $query;public $headers;function __construct($q=[],$h=[],private string $body='{}'){$this->query=new Bag($q);$this->headers=new Bag($h);}function getContent(){return $this->body;}}
 class Response {function __construct(public string $body='',public int $status=200){}}
}
namespace {
class Drupal { static $client; static $lock; static function service($id){return self::$client;} static function lock(){return self::$lock;} }
require __DIR__.'/../drupal/web/modules/custom/balto_payments/src/Service/MercadoPagoLiveClient.php';
require __DIR__.'/../drupal/web/modules/custom/balto_payments/src/Plugin/Commerce/PaymentGateway/MercadoPagoLive.php';
class Order implements \Drupal\commerce_order\Entity\OrderInterface {
 public $state='draft'; public $gateway='mercado_pago_live';
 function getState(){return new class($this->state){function __construct(private $s){} function getId(){return $this->s;}};}
 function get($f){return (object)['target_id'=>$this->gateway];} function id(){return 123;} function uuid(){return 'order-test';}
 function getTotalPrice(){return new \Drupal\commerce_price\Price('3.00','PEN');}
}
class Storage {
 public $payments=[];
 function loadByProperties($p){return $this->payments;}
 function create($data){return new class($this,$data){function __construct(private $s,private $d){} function save(){$this->s->payments[]=$this->d;}};}
}
$order=new Order();$storage=new Storage();
Drupal::$lock=new class { public $available=true; public $released=0; function acquire($n){return $this->available;} function release($n){$this->released++;} };
Drupal::$client=new class {public $remote; function sellerId(){return '55';} function api($m,$p){return $this->remote;} function approvedPaymentId($o){return '789';}};
$gateway=new \Drupal\balto_payments\Plugin\Commerce\PaymentGateway\MercadoPagoLive();
$gateway->parentEntity=new class{function id(){return 'mercado_pago_live';}};
$gateway->entityTypeManager=new class($storage){function __construct(private $s){} function getStorage($name){return $this->s;}};
$valid=['external_reference'=>\Drupal\balto_payments\Service\MercadoPagoLiveClient::reference($order),'collector_id'=>55,'live_mode'=>true,'status'=>'approved','id'=>789,'currency_id'=>'PEN','transaction_amount'=>3];
$count=0;
$reject=function($fn,$name)use(&$count){try{$fn();}catch(\Drupal\commerce_payment\Exception\PaymentGatewayException){echo "OK: $name\n";$count++;return;}throw new \RuntimeException("No rechazó: $name");};
foreach(['external_reference'=>'other-order','collector_id'=>99,'live_mode'=>false,'status'=>'pending','currency_id'=>'USD','transaction_amount'=>2,'id'=>790] as $key=>$value){
 Drupal::$client->remote=array_replace($valid,[$key=>$value]);
 $reject(fn()=>$gateway->confirm($order,'789'),"Rechaza $key incorrecto");
 if($storage->payments)throw new \RuntimeException('Registró un pago inválido');
}
Drupal::$client->remote=$valid;
$order->state='canceled';$reject(fn()=>$gateway->confirm($order,'789'),'Pedido cancelado');$order->state='draft';
$order->gateway='otro';$reject(fn()=>$gateway->confirm($order,'789'),'Pasarela distinta');$order->gateway='mercado_pago_live';
$reject(fn()=>$gateway->confirm($order,'abc'),'Identificador inválido');
Drupal::$lock->available=false;$reject(fn()=>$gateway->confirm($order,'789'),'Bloqueo ocupado');Drupal::$lock->available=true;
$gateway->confirm($order,'789');$gateway->confirm($order,'789');
if(count($storage->payments)!==1 || $storage->payments[0]['test']!==false)throw new \RuntimeException('Pago duplicado o mal marcado');
echo "OK: Confirmación y reintento registran un solo pago\n";$count++;
putenv('BALTO_MERCADO_PAGO_WEBHOOK_SECRET=unit-only-secret');
foreach ([
 new \Symfony\Component\HttpFoundation\Request(),
 new \Symfony\Component\HttpFoundation\Request(['data_id'=>'789'],['x-request-id'=>'req','x-signature'=>'ts=123,v1=invalid']),
 new \Symfony\Component\HttpFoundation\Request(['data_id'=>'bad'],['x-request-id'=>'req','x-signature'=>'ts=123,v1=invalid']),
] as $request) {
 if($gateway->onNotify($request)->status!==401)throw new \RuntimeException('Firma inválida aceptada');
 echo "OK: Notificación inválida rechazada antes de consultar el proveedor\n";$count++;
}
putenv('BALTO_MERCADO_PAGO_WEBHOOK_SECRET');
echo "$count comprobaciones aisladas correctas; integración Drupal, firma, stock y concurrencia pendientes.\n";
}
