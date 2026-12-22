<?php

declare(strict_types=1);

namespace Drupal\vet_api\Service;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\commerce_product\Entity\ProductInterface;

/** Server-rendered metadata is available to crawlers without JavaScript. */
final class ProductMetadata {

  public static function attach(array &$attachments): void {
    $product = \Drupal::routeMatch()->getParameter('commerce_product');
    if (!$product instanceof ProductInterface || $product->bundle() !== 'vet_product' || !$product->isPublished()) return;
    $variation = $product->getDefaultVariation();
    if (!$variation?->isPublished()) return;
    $row = \Drupal::service('vet_api.catalog')->present($product);
    $url = $product->toUrl('canonical', ['absolute' => TRUE])->toString();
    $description = trim(preg_replace('/\s+/u', ' ', $row['description']));
    $description = mb_substr($row['name'] . '. ' . $row['price'] . '. ' . $description, 0, 160);
    $image = $row['image_url'];
    if ($image !== '' && !preg_match('#^https?://#', $image)) {
      $image = \Drupal::request()->getSchemeAndHttpHost() . $image;
    }
    $meta = static function (string $key, string $value, bool $property = FALSE) use (&$attachments): void {
      if ($value === '') return;
      $attachments['#attached']['html_head'][] = [
        ['#tag' => 'meta', '#attributes' => [($property ? 'property' : 'name') => $key, 'content' => $value]],
        'balto_' . $key,
      ];
    };
    $meta('description', $description);
    foreach (['og:type' => 'product', 'og:title' => $row['name'] . ' · ' . $row['price'] . ' | BALTO',
      'og:description' => $description, 'og:url' => $url, 'og:image' => $image,
      'og:site_name' => 'BALTO Veterinaria', 'product:price:amount' => $row['price_number'],
      'product:price:currency' => $row['currency']] as $key => $value) $meta($key, $value, TRUE);
    $meta('twitter:card', 'summary_large_image');
    $schema = [
      '@context' => 'https://schema.org', '@type' => 'Product', '@id' => $url . '#product',
      'name' => $row['name'], 'description' => $row['description'] ?: $row['name'], 'sku' => $row['sku'],
      'url' => $url, 'category' => $row['category'],
      'offers' => ['@type' => 'Offer', 'url' => $url, 'priceCurrency' => $row['currency'],
        'price' => $row['price_number'], 'availability' => 'https://schema.org/' . ($row['available'] ? 'InStock' : 'OutOfStock'),
        'seller' => ['@type' => 'Organization', 'name' => 'BALTO Veterinaria']],
    ];
    if ($image !== '') $schema['image'] = [$image];
    $json = json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $attachments['#attached']['html_head'][] = [
      ['#tag' => 'script', '#attributes' => ['type' => 'application/ld+json'], '#value' => Markup::create($json)],
      'balto_product_schema',
    ];
    (new CacheableMetadata())->addCacheableDependency($product)->addCacheableDependency($variation)
      ->addCacheContexts(['url.site', 'languages:language_interface'])->setCacheMaxAge(300)->applyTo($attachments);
  }

}
