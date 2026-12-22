<?php
/** Privacidad, permisos y presentación con datos temporales revertidos y sin correos reales. */
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\vet_api\Controller\CatalogController;
use Drupal\vet_api\Controller\GuestOrderController;
use Drupal\vet_api\Controller\ReceiptController;
use Drupal\vet_api\Service\GuestOrderAccess;
use Drupal\vet_api\Service\OrderProgress;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

function guest_check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); echo 'OK: ' . $message . PHP_EOL; }
$container=\Drupal::getContainer();$originalMail=$container->get('plugin.manager.mail');
$fakeMail=new class extends \Drupal\Core\Mail\MailManager {
  public function __construct() {}
  public array $calls=[];
  public function mail($module,$key,$to,$langcode,$params=[],$reply=NULL,$send=TRUE) { $this->calls[]=compact('module','key','to','params'); return ['result'=>TRUE]; }
};
$container->set('plugin.manager.mail',$fakeMail);
$dispatcher=\Drupal::service('event_dispatcher');$detached=[];
foreach($dispatcher->getListeners() as $event=>$listeners) foreach($listeners as $listener){
  $obj=is_array($listener)?$listener[0]:$listener;$class=is_object($obj)?get_class($obj):(string)$obj;
  if(preg_match('/balto_automation|balto_sunat|Mail|Receipt/i',$class)){$detached[]=[$event,$listener,$dispatcher->getListenerPriority($event,$listener)??0];$dispatcher->removeListener($event,$listener);}
}
$storage=\Drupal::entityTypeManager()->getStorage('commerce_order');$source=$storage->loadUnchanged(80);$before=[$source->getState()->getId(),$source->getTotalPaid()->getNumber()];
$queue=\Drupal::queue('vet_guest_order_notice');$queueBefore=$queue->numberOfItems();
$transaction=\Drupal::database()->startTransaction();$pushed=FALSE;
try{
  $create=function()use($storage,$source){
    $items=[];foreach($source->getItems()as $src){$i=\Drupal::entityTypeManager()->getStorage('commerce_order_item')->create(['type'=>$src->bundle(),'purchased_entity'=>$src->getPurchasedEntity(),'quantity'=>$src->getQuantity(),'unit_price'=>$src->getUnitPrice(),'overridden_unit_price'=>TRUE]);$i->save();$items[]=$i;}
    $o=$storage->create(['type'=>$source->bundle(),'store_id'=>$source->getStoreId(),'uid'=>0,'mail'=>'guest-check@example.invalid','order_items'=>$items,'state'=>'draft','cart'=>TRUE,'payment_gateway'=>'pago_simulado','checkout_flow'=>'default','checkout_step'=>'payment']);$o->save();return $o;
  };
  $order=$create();$order->getState()->applyTransitionById('place');$order->save();$order=$storage->loadUnchanged($order->id());
  guest_check($queue->numberOfItems()===$queueBefore+1,'Una compra invitada encola un único enlace privado');
  $order->save();guest_check($queue->numberOfItems()===$queueBefore+1,'Guardar el pedido no duplica ese correo');
  $payload=NULL;
  foreach (\Drupal::database()->select('queue','q')->fields('q',['data'])->condition('name','vet_guest_order_notice')->execute()->fetchCol() as $raw) {
    $candidate=unserialize($raw,['allowed_classes'=>FALSE]);
    if ((int)($candidate['order_id']??0)===(int)$order->id()) { $payload=$candidate; break; }
  }
  if (!$payload) throw new RuntimeException('No se encontró la tarea temporal del pedido.');
  $token=basename(parse_url($payload['url'],PHP_URL_PATH));
  guest_check(GuestOrderAccess::valid($order,$token),'El enlace emitido autoriza su pedido concreto');
  guest_check(!GuestOrderAccess::valid($order,str_repeat('a',43)),'Un enlace incorrecto no da acceso');
  $other=$create();$other->getState()->applyTransitionById('place');$other->save();
  guest_check(!GuestOrderAccess::valid($other,$token),'El enlace de un pedido no abre otro');
  $data=$order->getData('balto_guest_access');guest_check(!in_array($token,$data,TRUE),'El pedido almacena la comprobación del enlace, no el secreto del correo');
  $copy=clone $order;$copy->setData('balto_guest_access',$data+[]);$expired=$data;$expired['expires']=time()-1;$copy->setData('balto_guest_access',$expired);
  guest_check(!GuestOrderAccess::valid($copy,$token),'Un enlace vencido no abre el pedido');
  $worker=\Drupal::service('plugin.manager.queue_worker')->createInstance('vet_guest_order_notice');$worker->processItem($payload);$worker->processItem($payload);
  guest_check(count($fakeMail->calls)===1 && str_contains($fakeMail->calls[0]['params']['body'],$payload['url']),'El correo simulado incluye el enlace y no se duplica al reprocesar');
  $request=Request::create('https://balto.mijaelflores.dev/');$request->setSession(new Session(new MockArraySessionStorage()));
  \Drupal::service('request_stack')->push($request);$pushed=TRUE;
  guest_check(!GuestOrderAccess::hasGrant($order),'Una sesión nueva no puede abrir el seguimiento todavía');
  $controller=GuestOrderController::create($container);$redirect=$controller->redeem($order,$token,$request);
  guest_check($redirect->getStatusCode()===303 && !str_contains($redirect->getTargetUrl(),$token),'El acceso elimina el secreto de la dirección antes de mostrar el pedido');
  guest_check(GuestOrderAccess::hasGrant($order) && !GuestOrderAccess::hasGrant($other),'La nueva sesión solo autoriza ese pedido');
  $receipt=ReceiptController::create($container);
  // Placing both fixtures populated the original checkout session. Simulate
  // returning from a fresh browser using only the private email link.
  foreach ([$order, $other] as $fixture) {
    \Drupal::service('commerce_cart.cart_session')->deleteCartId($fixture->id(), \Drupal\commerce_cart\CartSessionInterface::COMPLETED);
  }
  guest_check($receipt->access($order,new AnonymousUserSession())->isAllowed() && !$receipt->access($other,new AnonymousUserSession())->isAllowed(),'El PDF respeta el mismo acceso privado por pedido');
  $view=$controller->view($order);$html=(string)\Drupal::service('renderer')->renderInIsolation($view);
  guest_check(str_contains($html,'Ver comprobante PDF'),'El invitado puede ver seguimiento y comprobante después de abrir el correo');
  $order=$storage->loadUnchanged($order->id());$dates=$order->getData('balto_progress_dates');$registered=$dates['validation']??0;
  $order->getState()->applyTransitionById('prepare');$order->save();$order->getState()->applyTransitionById('ready');$order->save();
  $dates=$order->getData('balto_progress_dates');guest_check($registered>0 && ($dates['fulfillment']??0)>0 && ($dates['ready']??0)>0,'Cada cambio de preparación registra su fecha real');
  $order->save();guest_check($order->getData('balto_progress_dates')['validation']===$registered,'Los cambios de correo no alteran la fecha original');
  $progress=OrderProgress::build($order);$html=(string)\Drupal::service('renderer')->renderInIsolation($progress);guest_check(substr_count($html,'<time')===3,'El seguimiento muestra las fechas registradas');
  $oldProgress=OrderProgress::build($source);$oldHtml=(string)\Drupal::service('renderer')->renderInIsolation($oldProgress);guest_check(!str_contains($oldHtml,'<time')||substr_count($oldHtml,'<time')===1,'No se inventan fechas históricas de preparación o entrega');
  \Drupal::service('request_stack')->pop();$pushed=FALSE;
  $newPayload=GuestOrderAccess::issue($order);$order->save();guest_check(!GuestOrderAccess::valid($order,$token),'Un nuevo enlace revoca el anterior');
  $catalog=\Drupal::service('vet_api.catalog');guest_check(in_array('Dog Chow',$catalog->suggestions('dog chwo','','',FALSE),TRUE),'El buscador sugiere Dog Chow para dog chwo');
  guest_check($catalog->suggestions('producto-que-no-existe','','')===[],'No se inventan sugerencias para una búsqueda sin relación');
  $build=CatalogController::create($container)->catalog(new Request(['q'=>'dog chwo','species'=>'perro','sort'=>'precio_asc']));
  $html=(string)\Drupal::service('renderer')->renderInIsolation($build);guest_check(str_contains($html,'Dog Chow')&&str_contains($html,'Quisiste decir'),'La sugerencia aparece en la página de búsqueda');
  require_once DRUPAL_ROOT.'/themes/custom/vet_theme/vet_theme.theme';
  $ids=\Drupal::entityTypeManager()->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('type','servicio')->condition('status',1)->range(0,1)->execute();
  $node=\Drupal::entityTypeManager()->getStorage('node')->load(reset($ids));$vars=['node'=>$node];vet_theme_preprocess_node($vars);parse_str(parse_url($vars['service_appointment_url'],PHP_URL_QUERY),$query);
  guest_check(str_contains($query['text']??'',$node->label()),'El mensaje de cita incluye el servicio elegido');
}
finally{
 if($pushed)\Drupal::service('request_stack')->pop();
 \Drupal::service('commerce_payment.order_updater')->updateOrders();$transaction->rollBack();unset($transaction);
 foreach($detached as[$event,$listener,$priority])$dispatcher->addListener($event,$listener,$priority);
 $container->set('plugin.manager.mail',$originalMail);$storage->resetCache();
}
$after=$storage->loadUnchanged(80);guest_check([$after->getState()->getId(),$after->getTotalPaid()->getNumber()]===$before,'El pedido 45 y su pago se conservan');
guest_check($queue->numberOfItems()===$queueBefore,'Las tareas temporales se revirtieron');
echo "Pruebas revertidas, sin correos reales ni cobros.\n";
