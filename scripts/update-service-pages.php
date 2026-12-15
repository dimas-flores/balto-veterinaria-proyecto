<?php

/** Alias legibles para los servicios existentes y para nuevas instalaciones. */

use Drupal\path_alias\Entity\PathAlias;

$nodes = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties(['type' => 'servicio']);
$aliases = \Drupal::entityTypeManager()->getStorage('path_alias');
foreach ($nodes as $node) {
  $path = '/node/' . $node->id();
  $slug = \Drupal::transliteration()->transliterate(mb_strtolower($node->label()), 'en');
  $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
  $alias = '/servicios/' . $slug;
  $existing = $aliases->loadByProperties(['path' => $path, 'alias' => $alias]);
  if (!$existing) {
    $other = $aliases->loadByProperties(['alias' => $alias]);
    if ($other) {
      $alias .= '-' . $node->id();
    }
    PathAlias::create(['path' => $path, 'alias' => $alias, 'langcode' => 'es'])->save();
  }
}
echo "Alias de servicios actualizados.\n";
