#!/usr/bin/env bash
# Recupera únicamente los dos archivos de checkout para revisar sus diferencias.
set -euo pipefail
umask 077
root="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$root"
snapshot=$(mktemp -d "$root/checkout-XXXXXXXX")
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
ssh "${opts[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo tar -czf - drupal/web/modules/custom/balto_payments/src/PluginForm/MercadoPagoLiveForm.php drupal/web/modules/custom/vet_api/src/Plugin/Commerce/CheckoutPane/OrderConfirmation.php' > "$snapshot/source.tar.gz"
tar -xzf "$snapshot/source.tar.gz" -C "$snapshot"
printf 'Inspección guardada: %s\nNo se modificó AWS ni se copiaron credenciales.\n' "$snapshot"
