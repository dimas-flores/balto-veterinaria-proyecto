<?php

/** Precios académicos de catálogo; no cambia pedidos existentes. */
use Drupal\commerce_price\Price;

$storage = \Drupal::entityTypeManager()->getStorage('commerce_product_variation');
$ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->execute();
$originals = \Drupal::state()->get('balto.demo.original_prices', []);
$count = 0;
foreach ($storage->loadMultiple($ids) as $variation) {
  $price = $variation->getPrice();
  if (!$price || $price->getCurrencyCode() !== 'PEN') {
    continue;
  }
  $originals[$variation->id()] ??= $price->toArray();
  // Guardar el precio anterior antes de modificar la variación.
  \Drupal::state()->set('balto.demo.original_prices', $originals);
  $variation->setPrice(new Price('3.00', 'PEN'));
  $variation->save();
  $count++;
}
echo "$count variaciones con precio de demostración S/ 3.00. Pedidos existentes conservados.\n";
