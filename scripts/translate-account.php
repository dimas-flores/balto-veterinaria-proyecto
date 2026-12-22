<?php

/**
 * Traducciones al español que faltan en el paquete oficial 11.4.12 (área de cuenta).
 * Es repetible: crea o actualiza cada cadena. Uso: drush php:script scripts/translate-account.php
 */
$map = [
  'Are you sure you want to log out?' => '¿Seguro que quieres cerrar sesión?',
  'Required if you want to change the <em>Email address</em> or the <em>Password</em> field below. <a href=":request_new_url" title="Send password reset instructions via email.">Reset your password</a>.' => 'Obligatoria si quieres cambiar el <em>correo electrónico</em> o la <em>contraseña</em> de abajo. <a href=":request_new_url" title="Enviar instrucciones para restablecer la contraseña por correo.">Restablecer mi contraseña</a>.',
  'Reset your password' => 'Restablecer mi contraseña',
  'Send password reset instructions via email.' => 'Enviar instrucciones para restablecer la contraseña por correo.',
  'Social Authentications' => 'Cuentas conectadas',
  'Network' => 'Red',
  'Provider User ID' => 'ID en el proveedor',
  'Authenticate' => 'Conectar',
];
$storage = \Drupal::service('locale.storage');
foreach ($map as $source => $translation) {
  $string = $storage->findString(['source' => $source, 'context' => '']);
  if (!$string) {
    $string = $storage->createString(['source' => $source, 'context' => '']);
    $string->save();
  }
  $existing = $storage->findTranslation(['language' => 'es', 'lid' => $string->getId()]);
  if ($existing && $existing->isTranslation()) {
    $existing->setString($translation)->setCustomized()->save();
    echo "actualizada: ", substr($source, 0, 48), "\n";
  }
  else {
    $storage->createTranslation(['lid' => $string->getId(), 'language' => 'es', 'translation' => $translation])->save();
    echo "creada: ", substr($source, 0, 48), "\n";
  }
}
