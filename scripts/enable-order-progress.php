<?php
/** Solo configura el recorrido; no cambia el estado de ningún pedido existente. */
$config = \Drupal::configFactory()->getEditable('commerce_order.commerce_order_type.default');
$before = $config->get('workflow');
if (!in_array($before, ['order_default_validation', 'balto_pickup'], TRUE)) throw new RuntimeException('El flujo existente requiere revisión antes de cambiarlo.');
$definition = \Drupal::service('plugin.manager.workflow')->getDefinition('balto_pickup');
$states = array_keys($definition['states']);
$existing = \Drupal::database()->select('commerce_order', 'o')->fields('o', ['state'])->distinct()->execute()->fetchCol();
foreach ($existing as $state) if (!in_array($state, $states, TRUE)) throw new RuntimeException('Estado existente sin equivalencia: ' . $state);
$config->set('workflow', 'balto_pickup')->save();
echo "Recorrido de preparación activado. No se modificaron estados, pagos ni stock existentes.\n";
