<?php

declare(strict_types=1);

namespace Drupal\vet_api\Service;

use Drupal\commerce_product\Entity\ProductInterface;

/** Specifications from the published title or a cited manufacturer record. */
final class ProductDetails {

  public static function enrich(ProductInterface $product, array $row): array {
    static $verified = NULL;
    $module = \Drupal::service('extension.list.module')->getPath('vet_api');
    $verified ??= json_decode(file_get_contents(DRUPAL_ROOT . '/' . $module . '/data/product-details.json'), TRUE, flags: JSON_THROW_ON_ERROR);
    $details = $verified[$row['sku']] ?? [];
    $brand = '';
    if (preg_match('/\b(Canbo|Pro\s?Plan|Dog\s?Chow|Cat\s?Chow|Ricocan|Ricocat|Mimaskot|Nutrican|Whiskas|Pedigree|Petsfun|Pet[\x27’]?s\s?Fun|Pet\s?Care|Pet\s?Line|Vetlinex|Vetline|Frontline|Drontal|Bravecto|Seresto|Hartz|Dermoxil|Basa|RasCat)\b/iu', $row['name'], $matches)) $brand = $matches[1];
    $presentation = '';
    $presentation_label = 'Presentación';
    if (preg_match('/\d+(?:[.,]\d+)?\s*(?:a|–|-)\s*\d+(?:[.,]\d+)?\s*kg\b/iu', $row['name'], $matches)) {
      // A medicine's patient-weight range must never be labeled pack weight.
      $presentation = $matches[0]; $presentation_label = 'Rango de peso indicado';
    }
    elseif (preg_match('/\d+(?:[.,]\d+)?\s*(?:kg|g|ml|l|cm)\b/iu', $row['name'], $matches)) $presentation = $matches[0];
    elseif (preg_match('/\bTalla\s+(?:[0-9]+|[SMLX]+)\b/iu', $row['name'], $matches)) $presentation = $matches[0];
    $row['brand'] = $details['brand'] ?? $brand;
    $row['presentation'] = $details['presentation'] ?? $presentation;
    $row['presentation_label'] = $presentation_label;
    $row['composition'] = $details['composition'] ?? '';
    $row['composition_source'] = $details['source'] ?? '';
    // Optional managed fields take precedence if the shop adds them in Drupal.
    foreach (['field_brand' => 'brand', 'field_pack_size' => 'presentation', 'field_ingredients' => 'composition'] as $field => $key) {
      if ($product->hasField($field) && !$product->get($field)->isEmpty()) $row[$key] = trim(strip_tags((string) $product->get($field)->value));
    }
    // Only replace the original imported asset, never a photo uploaded by BALTO.
    $original = $product->get('field_photo')->entity?->getFileUri() ?? '';
    if (!empty($details['photo']) && basename($original) === $row['sku'] . '.jpg') {
      $row['image_url'] = base_path() . $module . '/img/products/' . $details['photo'];
      $row['card_image_url'] = $row['image_url'];
      $row['card_image_srcset'] = '';
      $row['image_width'] = $details['width']; $row['image_height'] = $details['height'];
      $row['image_alt'] = $row['name'];
    }
    return $row;
  }

}
