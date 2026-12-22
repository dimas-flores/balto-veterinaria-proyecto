<?php
/** Solo lecturas: compara la consulta compacta con las APIs existentes. */
use Drupal\vet_api\Controller\ApiController;
use Symfony\Component\HttpFoundation\Request;

$api = ApiController::create(\Drupal::getContainer());
$decode = static fn($r) => json_decode($r->getContent(), TRUE, 64, JSON_THROW_ON_ERROR);
$check = static function ($a, $b, $label): void {
  if ($a !== $b) throw new RuntimeException($label);
  echo "OK: $label\n";
};
$contact = $decode($api->schedule());
foreach (['greeting', 'clinical', 'schedule', 'delivery'] as $intent) {
  $packet = $decode($api->chatData(new Request(['intent' => $intent])));
  $check($packet['contact'], $contact, "Contacto en $intent");
  $check($packet['response'], $contact, "Datos de horario en $intent");
}
foreach (['services', 'service_prices', 'overview'] as $intent) {
  $packet = $decode($api->chatData(new Request(['intent' => $intent])));
  $check($packet['response'], $decode($api->services()), "Servicios en $intent");
}
$packet = $decode($api->chatData(new Request(['intent' => 'categories'])));
$check($packet['response'], $decode($api->categories()), 'Categorías reales');
$packet = $decode($api->chatData(new Request(['intent' => 'catalog'])));
$check($packet['response'], $decode($api->products(new Request())), 'Catálogo con precios y stock actuales');
foreach (['dog chow', 'producto-inexistente-fixture'] as $q) {
  $packet = $decode($api->chatData(new Request(['intent' => 'product', 'q' => $q, 'species' => 'perro'])));
  $check($packet['response'], $decode($api->products(new Request(['q' => $q, 'species' => 'perro']))), "Búsqueda filtrada: $q");
}
$categories = $decode($api->categories())['data'];
if ($categories) {
  $category = $categories[0];
  $text = strtolower(\Drupal::transliteration()->transliterate($category['name'], 'es'));
  $packet = $decode($api->chatData(new Request(['intent' => 'category', 'category_text' => $text, 'species' => 'gato'])));
  parse_str(parse_url($packet['plan']['path'], PHP_URL_QUERY) ?: '', $filters);
  if (isset($filters['category'])) {
    $check($filters['category'], (string) $category['id'], 'Categoría resuelta por nombre');
    $check($packet['response'], $decode($api->products(new Request($filters))), 'Categoría y especie preservadas');
  }
}
echo "Consultas de integración terminadas sin modificar productos, stock ni pedidos.\n";
