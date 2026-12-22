#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php -l scripts/enable-simulated-payment.php
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-simulated.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-simulated\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" scripts/enable-simulated-payment.php "ubuntu@3.211.103.160:$stage/enable.php"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
backup=$(mktemp -d /opt/balto-veterinaria/backups/simulated-payment-XXXXXXXX)
docker compose exec -T drupal drush config:get commerce_payment.commerce_payment_gateway.pago_simulado --format=yaml > "$backup/pago_simulado.yml" </dev/null
target="/tmp/$(basename "$1").php"
trap 'docker compose exec -T drupal rm -f "$target" </dev/null || true' EXIT
docker compose cp "$1/enable.php" "drupal:$target" </dev/null
docker compose exec -T drupal drush php:script "$target" </dev/null
docker compose exec -T drupal drush cr </dev/null
printf 'Configuración anterior guardada en: %s\n' "$backup"
REMOTE
