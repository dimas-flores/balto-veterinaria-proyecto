#!/usr/bin/env bash
# Añade solo el enlace al comprobante, conservando el módulo remoto.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php -l drupal/web/modules/custom/vet_api/vet_api.module
fragment=$(mktemp /tmp/balto-receipt.XXXXXXXX)
trap 'rm -f "$fragment"' EXIT
python3 - "$fragment" <<'PY'
from pathlib import Path
import sys
text=Path('drupal/web/modules/custom/vet_api/vet_api.module').read_text()
start=text.index('function _vet_api_order_receipt_link(')
end=text.index('\n}\n',start)+3
Path(sys.argv[1]).write_text(text[start:end])
PY
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-receipt-deploy.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-receipt-deploy\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" "$fragment" "ubuntu@3.211.103.160:$stage/fragment.php"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
module=drupal/web/modules/custom/vet_api/vet_api.module
backup=$(mktemp -d /opt/balto-veterinaria/backups/admin-receipt-XXXXXXXX)
cp -p "$module" "$backup/vet_api.module"
old_image=$(docker inspect "$(docker compose ps -q drupal)" --format '{{.Image}}')
rollback() {
 result=$?
 trap - EXIT
 if ((result)); then
  echo "Falló la actualización. Restaurando respaldo: $backup" >&2
  cp -p "$backup/vet_api.module" "$module"
  docker image tag "$old_image" balto-drupal:local
  docker compose up -d --no-deps --force-recreate drupal </dev/null || true
 fi
 exit "$result"
}
trap rollback EXIT
python3 - "$1/fragment.php" <<'PY'
from pathlib import Path
import re,sys
path=Path('drupal/web/modules/custom/vet_api/vet_api.module')
text=path.read_text()
fragment=Path(sys.argv[1]).read_text()
hook=r'(function vet_api_commerce_order_view\([^\n]+\): void \{\n)'
if 'function _vet_api_order_receipt_link(' in text:
    if fragment not in text or '_vet_api_order_receipt_link($build, $order);' not in text:
        raise SystemExit('Existe otra implementación del botón; revisar antes de reemplazar.')
else:
    text,count=re.subn(hook,lambda m:m.group()+'  _vet_api_order_receipt_link($build, $order);\n',text,count=1)
    if count!=1:
        raise SystemExit('No se encontró el detalle de pedido esperado.')
    text+='\n/** Descarga administrativa del comprobante. */\n'+fragment
    path.write_text(text)
PY
docker compose build drupal </dev/null
docker compose up -d --no-deps drupal </dev/null
docker compose exec -T drupal php -l web/modules/custom/vet_api/vet_api.module </dev/null
docker compose exec -T drupal drush cr </dev/null
printf 'Botón instalado. Abre Pedidos → Ver → Descargar comprobante PDF. Respaldo: %s\n' "$backup"
REMOTE
