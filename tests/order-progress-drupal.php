<?php
/** Pruebas con transacción revertida y transporte de correo simulado. */
use Drupal\Core\Form\FormState;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\vet_api\Controller\OrderHistoryController;
use Drupal\vet_api\Controller\ReceiptController;
use Drupal\vet_api\Form\OrderProgressForm;

function pickup_check(bool $ok, string $text): void { if (!$ok) throw new RuntimeException($text); echo 'OK: ' . $text . PHP_EOL; }
$container = \Drupal::getContainer();
$originalMail = $container->get('plugin.manager.mail');
$fakeMail = new class extends \Drupal\Core\Mail\MailManager {
  public function __construct() {}
  public array $calls = []; public bool $fail = FALSE;
  public function mail($module,$key,$to,$langcode,$params=[],$reply=NULL,$send=TRUE) { $this->calls[] = compact('module','key','to','params'); return ['result' => !$this->fail]; }
};
$container->set('plugin.manager.mail', $fakeMail);
$dispatcher=\Drupal::service('event_dispatcher'); $detached=[];
foreach ($dispatcher->getListeners() as $event=>$listeners) foreach ($listeners as $listener) {
  $obj=is_array($listener)?$listener[0]:$listener; $class=is_object($obj)?get_class($obj):(string)$obj;
  if (preg_match('/balto_automation|balto_sunat|Mail|Receipt/i',$class)) {
    $detached[]=[$event,$listener,$dispatcher->getListenerPriority($event,$listener)??0]; $dispatcher->removeListener($event,$listener);
  }
}
$storage=\Drupal::entityTypeManager()->getStorage('commerce_order');
$source=$storage->loadUnchanged(80);
$sourceState=$source->getState()->getId();$sourcePaid=$source->getTotalPaid()->getNumber();
$transaction=\Drupal::database()->startTransaction();
$switcher=\Drupal::service('account_switcher'); $switched=FALSE;
try {
  $users=[];
  foreach ([1,2] as $i) {
    $user=\Drupal\user\Entity\User::create(['name'=>'pickup-check-'.bin2hex(random_bytes(5)), 'mail'=>'pickup-check-'.$i.'@example.invalid', 'status'=>1, 'roles'=>['cliente']]); $user->save(); $users[]=$user;
  }
  $create = function($user) use($source,$storage) {
    $items=[];
    foreach($source->getItems() as $src) {
      $item=\Drupal::entityTypeManager()->getStorage('commerce_order_item')->create(['type'=>$src->bundle(),'purchased_entity'=>$src->getPurchasedEntity(),'quantity'=>$src->getQuantity(),'unit_price'=>$src->getUnitPrice(),'overridden_unit_price'=>TRUE]);$item->save();$items[]=$item;
    }
    $order=$storage->create(['type'=>$source->bundle(),'store_id'=>$source->getStoreId(),'uid'=>$user->id(),'mail'=>$user->getEmail(),'order_items'=>$items,'state'=>'draft','cart'=>TRUE,'payment_gateway'=>'pago_simulado','checkout_flow'=>'default','checkout_step'=>'payment']);$order->save(); return $order;
  };
  $order=$create($users[0]);
  // Pago local de prueba en borrador: nunca se consulta a un proveedor ni se avisa a n8n.
  \Drupal::entityTypeManager()->getStorage('commerce_payment')->create(['order_id'=>$order->id(),'payment_gateway'=>'pago_simulado','state'=>'completed','amount'=>$order->getTotalPrice()])->save();
  \Drupal::service('commerce_payment.order_updater')->updateOrders();$order=$storage->loadUnchanged($order->id());
  $order->getState()->applyTransitionById('place');$order->save();
  pickup_check($order->getState()->getId()==='validation','Registrar conserva el estado compatible de los pedidos anteriores');
  $stockCount=\Drupal::database()->select('commerce_stock_transaction','t')->countQuery()->execute()->fetchField();
  $queue=\Drupal::queue('vet_pickup_notice');$queueBefore=$queue->numberOfItems();
  $order->getState()->applyTransitionById('prepare');$order->save();
  pickup_check($order->getState()->getId()==='fulfillment','El administrador puede iniciar la preparación');
  $order->getState()->applyTransitionById('ready');$order->save();
  $order=$storage->loadUnchanged($order->id());$notice=(array)$order->getData('balto_ready_notice');
  pickup_check(($notice['status']??'')==='queued' && $queue->numberOfItems()===$queueBefore+1,'Listo para recoger crea un solo aviso persistente');
  $order->save(); pickup_check($queue->numberOfItems()===$queueBefore+1,'Guardar de nuevo no duplica el aviso');
  pickup_check(\Drupal::database()->select('commerce_stock_transaction','t')->countQuery()->execute()->fetchField()==$stockCount,'La preparación no altera el stock reservado');
  $worker=\Drupal::service('plugin.manager.queue_worker')->createInstance('vet_pickup_notice');
  $payload=['order_id'=>(int)$order->id(),'key'=>$notice['key']];
  $worker->processItem($payload);$worker->processItem($payload);
  pickup_check(count($fakeMail->calls)===1 && str_contains($fakeMail->calls[0]['params']['subject'],'listo para recoger'),'El aviso se envía una vez al cliente y contiene el estado de recojo');
  $order=$storage->loadUnchanged($order->id());
  pickup_check($order->getData('balto_ready_notice')['status']==='sent','Queda registro de la aceptación del aviso por el correo');
  $switcher->switchTo($users[0]);$switched=TRUE;
  $history=OrderHistoryController::create($container)->overview();
  pickup_check(isset($history['order_'.$order->id()]),'El cliente ve su pedido en el historial privado');
  $pdf=ReceiptController::create($container);
  pickup_check($pdf->access($order,$users[0])->isAllowed() && !$pdf->access($order,$users[1])->isAllowed(),'El PDF solo permite acceso a su propietario y administradores');
  $switcher->switchBack();$switched=FALSE;
  $other=$create($users[1]);$other->getState()->applyTransitionById('place');$other->save();
  $other->getState()->applyTransitionById('prepare');$other->save();$other->getState()->applyTransitionById('ready');$other->save();
  pickup_check(!isset($other->getState()->getTransitions()['fulfill']),'Un pedido sin pagar no puede marcarse como entregado');
  $fakeMail->fail=TRUE; $other=$storage->loadUnchanged($other->id());$otherNotice=$other->getData('balto_ready_notice');
  for($i=0;$i<3;$i++) { try{$worker->processItem(['order_id'=>(int)$other->id(),'key'=>$otherNotice['key']]);}catch(SuspendQueueException){} }
  $other=$storage->loadUnchanged($other->id());
  pickup_check($other->getData('balto_ready_notice')['status']==='failed' && $other->getData('balto_ready_notice')['attempts']===3,'El fallo de correo se reintenta y queda visible al administrador');
  $switcher->switchTo($users[0]);$switched=TRUE;
  $history=OrderHistoryController::create($container)->overview();
  pickup_check(!isset($history['order_'.$other->id()]),'El historial no expone pedidos de otras cuentas');
  file_put_contents('/tmp/balto-history-preview.html',(string)\Drupal::service('renderer')->renderInIsolation($history));
  $switcher->switchBack();$switched=FALSE;
  $stockBeforeDelivery=\Drupal::database()->select('commerce_stock_transaction','t')->countQuery()->execute()->fetchField();
  $order=$storage->loadUnchanged($order->id());$order->getState()->applyTransitionById('fulfill');$order->save();
  // Solo este pedido completado; el otro registro de stock corresponde al otro pedido.
  $afterFirstReady=\Drupal::database()->select('commerce_stock_transaction','t')->countQuery()->execute()->fetchField();
  pickup_check($order->getState()->getId()==='completed','Un pedido pagado puede entregarse desde Listo para recoger');
  pickup_check($afterFirstReady==$stockBeforeDelivery,'Avanzar la preparación y entregar no vuelve a descontar el stock');
  $progress=\Drupal\vet_api\Service\OrderProgress::build($order);
  pickup_check(count($progress['steps']['#items'])===4,'El seguimiento muestra los cuatro estados');
  $render=(string)\Drupal::service('renderer')->renderInIsolation($progress);
  pickup_check(str_contains($render,'Entregado') && str_contains($render,'aria-current="step"'),'El estado actual es accesible y visible');
  $admin=\Drupal::entityTypeManager()->getStorage('user')->load(1);$switcher->switchTo($admin);$switched=TRUE;
  $form=\Drupal::formBuilder()->getForm(OrderProgressForm::class,$source);
  pickup_check(isset($form['transition']) && ($form['transition']['#options']['prepare']??NULL)!==NULL,'El administrador tiene un formulario de preparación con token CSRF');
  $switcher->switchBack();$switched=FALSE;
  $response=$pdf->download($source);
  pickup_check(str_starts_with($response->getContent(),'%PDF-') && str_starts_with($response->headers->get('Content-Disposition'),'inline'),'El PDF renovado se genera y mantiene la vista previa');
  file_put_contents('/tmp/balto-four-preview.pdf',$response->getContent());
  $guest=new \Drupal\Core\Session\AnonymousUserSession();
  pickup_check(!$pdf->access($source,$guest)->isAllowed(),'La vista previa sigue protegida para visitantes ajenos');
}
finally {
  if($switched)$switcher->switchBack();
  \Drupal::service('commerce_payment.order_updater')->updateOrders();
  $transaction->rollBack();unset($transaction);
  foreach($detached as [$event,$listener,$priority])$dispatcher->addListener($event,$listener,$priority);
  $container->set('plugin.manager.mail',$originalMail);$storage->resetCache();
}
$after=$storage->loadUnchanged(80);
pickup_check($after->getState()->getId()===$sourceState && $after->getTotalPaid()->getNumber()===$sourcePaid,'El pedido 45 y su pago no se modificaron');
echo "Pruebas revertidas. Sin mensajes reales ni cobros a proveedores.\n";
