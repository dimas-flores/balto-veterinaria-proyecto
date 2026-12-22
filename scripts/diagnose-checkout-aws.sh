#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php -l scripts/diagnose-checkout-runtime.php
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-checkout-check.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-checkout-check\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" scripts/diagnose-checkout-runtime.php "ubuntu@3.211.103.160:$stage/check.php"
report_root="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$report_root"
report=$(mktemp -d "$report_root/checkout-error-XXXXXXXX")
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" > "$report/status.txt" <<'REMOTE'
set -euo pipefail
cd /opt/balto-veterinaria
target="/tmp/$(basename "$1").php"
trap 'docker compose exec -T drupal rm -f "$target" </dev/null || true' EXIT
docker compose cp "$1/check.php" "drupal:$target" </dev/null
docker compose exec -T drupal drush php:script "$target" </dev/null
REMOTE
printf 'Diagnóstico guardado: %s/status.txt\n' "$report"
printf 'No se modificaron pedidos ni se crearon pagos.\n'
