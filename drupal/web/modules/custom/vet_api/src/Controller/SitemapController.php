<?php

declare(strict_types=1);

namespace Drupal\vet_api\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Url;

/** Only public, published storefront pages belong in search engines. */
final class SitemapController extends ControllerBase {

  public function index(): CacheableResponse {
    $xml = new \DOMDocument('1.0', 'UTF-8');
    $root = $xml->createElementNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'urlset');
    $xml->appendChild($root);
    $add = static function (string $url) use ($xml, $root): void {
      $entry = $xml->createElement('url');
      $entry->appendChild($xml->createElement('loc'))->appendChild($xml->createTextNode($url));
      $root->appendChild($entry);
    };
    foreach (['<front>', 'vet_api.catalog', 'vet_api.privacy', 'vet_api.purchase_terms'] as $route) {
      $add(Url::fromRoute($route, [], ['absolute' => TRUE])->toString());
    }
    $anonymous = new AnonymousUserSession();
    foreach (['commerce_product' => 'vet_product', 'node' => 'servicio'] as $type => $bundle) {
      $storage = $this->entityTypeManager()->getStorage($type);
      $query = $storage->getQuery()->accessCheck(FALSE)->condition('type', $bundle)->condition('status', 1);
      if ($type === 'commerce_product') $query->condition('variations.entity.status', 1);
      foreach ($storage->loadMultiple($query->execute()) as $entity) {
        if ($entity->access('view', $anonymous)) $add($entity->toUrl('canonical', ['absolute' => TRUE])->toString());
      }
    }
    $response = new CacheableResponse($xml->saveXML(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    $response->addCacheableDependency((new CacheableMetadata())
      ->setCacheTags(['commerce_product_list', 'commerce_product_variation_list', 'node_list', 'path_alias_list'])
      ->setCacheContexts(['url.site', 'languages:language_interface'])->setCacheMaxAge(3600));
    return $response;
  }

}
