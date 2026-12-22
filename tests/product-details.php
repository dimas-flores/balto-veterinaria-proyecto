<?php
namespace Drupal\commerce_product\Entity { interface ProductInterface {} }
namespace {
const DRUPAL_ROOT = __DIR__ . '/../drupal/web';
function base_path() { return '/'; }
class Drupal { static function service($id) { return new class {function getPath($name){return 'modules/custom/vet_api';}}; } }
require __DIR__.'/../drupal/web/modules/custom/vet_api/src/Service/ProductDetails.php';
class Product implements \Drupal\commerce_product\Entity\ProductInterface {
 function __construct(private string $uri){}
 function hasField($field){return false;}
 function get($field){return (object)['entity'=>new class($this->uri){function __construct(private string $uri){} function getFileUri(){return $this->uri;}}];}
}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);echo "OK: $message\n";}
function enrich($sku,$name,$photo){return \Drupal\vet_api\Service\ProductDetails::enrich(new Product($photo),['sku'=>$sku,'name'=>$name,'image_url'=>'original.jpg']);}
$row=enrich('canbo-adulto-15kg','Canbo Cordero Adulto Razas Medianas y Grandes 15 kg','public://products/canbo-adulto-15kg.jpg');
check($row['brand']==='Canbo' && $row['presentation']==='15 kg','Marca y contenido del SKU verificado');
check(str_contains($row['image_url'],'canbo-cordero-official.png') && str_starts_with($row['composition_source'],'https://www.canbo.pe/'),'Imagen y composición de fabricante');
$row=enrich('canbo-adulto-15kg','Canbo Cordero Adulto Razas Medianas y Grandes 15 kg','public://products/foto-subida-por-balto.jpg');
check($row['image_url']==='original.jpg','Conserva una fotografía subida por la tienda');
$row=enrich('bravecto-10-20kg','Bravecto 10 a 20 kg','public://products/bravecto-10-20kg.jpg');
check($row['presentation']==='10 a 20 kg' && $row['presentation_label']==='Rango de peso indicado','No confunde peso del paciente con peso del envase');
$row=enrich('unknown','Producto sin especificaciones','');
check($row['brand']==='' && $row['presentation']==='' && $row['composition']==='','No inventa marca, tamaño ni ingredientes');
}
