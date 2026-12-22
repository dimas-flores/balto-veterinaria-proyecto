#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php -l scripts/check-mercado-pago-runtime.php
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-mp-check.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-mp-check\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" scripts/check-mercado-pago-runtime.php "ubuntu@3.211.103.160:$stage/check.php"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" <<'REMOTE'
set -euo pipefail
cd /opt/balto-veterinaria
check_path="/tmp/$(basename "$1").php"
cleanup() {
 docker compose exec -T drupal rm -f "$check_path" </dev/null || true
 rm -f "$1/check.php"
 rmdir "$1" || true
}
trap 'cleanup "$1"' EXIT
docker compose cp "$1/check.php" "drupal:$check_path" </dev/null
docker compose exec -T drupal drush php:script "$check_path" </dev/null
REMOTE
