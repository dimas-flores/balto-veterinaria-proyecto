<?php

/**
 * Carga el catálogo referencial (precios de otras tiendas, stock de ejemplo).
 *
 * Se ejecuta una sola vez. Oculta (no borra) los productos de ejemplo BAL-*.
 */

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\Product;
use Drupal\commerce_product\Entity\ProductVariation;

if (\Drupal::state()->get('balto.seed.referencial.v1')) {
  echo "Catálogo referencial ya cargado; se conservan las ediciones.\n";
  return;
}
$entities = \Drupal::entityTypeManager();
$locations = $entities->getStorage('commerce_stock_location')->loadByProperties(['name' => 'Almacén central BALTO']);
$location = reset($locations);
$stores = $entities->getStorage('commerce_store')->loadMultiple();
$store = reset($stores);
if (!$location || !$store) {
  throw new \RuntimeException('Falta la tienda o el almacén BALTO.');
}
$categories = [];
foreach ($entities->getStorage('taxonomy_term')->loadByProperties(['vid' => 'categorias_productos']) as $term) {
  $categories[$term->label()] = $term->id();
}
$assets = is_dir(dirname(__DIR__) . '/assets') ? dirname(__DIR__) . '/assets' : dirname(__DIR__) . '/drupal/assets';
$directory = 'public://products';
\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
$items = json_decode(file_get_contents(__DIR__ . '/data/products-referencial.json'), TRUE, 512, JSON_THROW_ON_ERROR);
// Se valida todo antes de escribir.
foreach ($items as $item) {
  if (!isset($categories[$item['category']]) || !is_file($assets . '/referencial/' . $item['image'])) {
    throw new \RuntimeException('Categoría o imagen no encontrada: ' . $item['sku']);
  }
}
$variations = $entities->getStorage('commerce_product_variation');
$created = 0;
foreach ($items as $item) {
  if ($variations->loadByProperties(['sku' => $item['sku']])) {
    continue;
  }
  $file = \Drupal::service('file.repository')->writeData(file_get_contents($assets . '/referencial/' . $item['image']), $directory . '/' . $item['image'], FileExists::Replace);
  $file->setPermanent();
  $file->save();
  $variation = ProductVariation::create(['type' => 'vet_variation', 'sku' => $item['sku'], 'title' => $item['name'], 'status' => 1, 'price' => new Price($item['price'], 'PEN')]);
  $variation->save();
  Product::create([
    'type' => 'vet_product', 'title' => $item['name'], 'langcode' => 'es', 'uid' => 1, 'status' => 1,
    'stores' => [$store->id()], 'variations' => [$variation],
    'field_description' => ['value' => $item['description'], 'format' => 'plain_text'],
    'field_category' => ['target_id' => $categories[$item['category']]],
    'field_species' => array_map(static fn($species) => ['value' => $species], $item['species']),
    'field_photo' => ['target_id' => $file->id(), 'alt' => $item['name'] . ' (foto referencial)'],
  ])->save();
  if ($item['stock'] > 0) {
    \Drupal::service('commerce_stock.service_manager')->receiveStock($variation, $location->id(), '', $item['stock'], NULL, 'PEN', 'Inventario referencial BALTO');
  }
  $created++;
}
$hidden = 0;
foreach ($variations->loadMultiple($variations->getQuery()->accessCheck(FALSE)->condition('sku', 'BAL-', 'STARTS_WITH')->execute()) as $variation) {
  $product = $variation->getProduct();
  if ($product && $product->isPublished()) {
    $product->setUnpublished()->save();
    $hidden++;
  }
}
\Drupal::configFactory()->getEditable('vet_api.business')->set('catalog_is_example', TRUE)->save();
\Drupal::state()->set('balto.seed.referencial.v1', TRUE);
echo "Catálogo referencial: {$created} productos creados, {$hidden} de ejemplo ocultados.\n";
