#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php -l scripts/probe-simulated-checkout.php
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-payment-probe.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-payment-probe\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" scripts/probe-simulated-checkout.php "ubuntu@3.211.103.160:$stage/probe.php"
root="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$root"
report=$(mktemp -d "$root/payment-probe-XXXXXXXX")
set +e
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" > "$report/status.txt" 2>&1 <<'REMOTE'
set -euo pipefail
cd /opt/balto-veterinaria
target="/tmp/$(basename "$1").php"
trap 'docker compose exec -T drupal rm -f "$target" </dev/null || true' EXIT
docker compose cp "$1/probe.php" "drupal:$target" </dev/null
docker compose exec -T drupal chmod 644 "$target" </dev/null
docker compose exec -T -u www-data drupal drush php:script "$target" </dev/null
REMOTE
result=$?
set -e
printf 'Resultado guardado: %s/status.txt\n' "$report"
exit "$result"
