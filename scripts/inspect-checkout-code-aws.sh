#!/usr/bin/env bash
# Copia solo código de checkout para comparar la implementación instalada en AWS.
set -euo pipefail
umask 077
root="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$root"
snapshot=$(mktemp -d "$root/checkout-code-XXXXXXXX")
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
ssh "${opts[@]}" ubuntu@3.211.103.160 'cd /opt/balto-veterinaria && sudo docker compose exec -T drupal tar -czf - -C /opt/drupal/web/modules custom/vet_api/src/Service/CheckoutStockGuard.php custom/vet_api/src/Plugin/Commerce/PaymentGateway/SimulatedManual.php custom/vet_api/src/Plugin/Commerce/CheckoutFlow/BaltoCheckout.php contrib/commerce/modules/payment/src/Plugin/Commerce/CheckoutPane/PaymentProcess.php contrib/commerce/modules/payment/src/Plugin/Commerce/PaymentGateway/Manual.php contrib/commerce/modules/payment/src/Plugin/Commerce/CheckoutPane/PaymentInformation.php contrib/commerce/modules/order/src/Entity/Order.php' > "$snapshot/source.tar.gz"
tar -xzf "$snapshot/source.tar.gz" -C "$snapshot"
printf 'Código instalado guardado en: %s\n' "$snapshot"
printf 'Solo lectura: no se modificaron pedidos, pagos, stock ni configuración.\n'
