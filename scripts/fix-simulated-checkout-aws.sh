#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php tests/checkout-rollback.php
php tests/checkout-local-changes.php
package=$(mktemp -d /tmp/balto-simulated-fix.XXXXXXXX)
python3 - "$package" <<'PY'
import hashlib,json,pathlib,shutil,subprocess,sys
out=pathlib.Path(sys.argv[1])
inspected=pathlib.Path.home()/'.local/share/balto-dev/aws-inspection/checkout-code-fXRrkOOw'
guard='drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php'
init='scripts/prepare-automatic-payments.php'
entries=[]
for name,old in [(guard,(inspected/'custom/vet_api/src/Service/CheckoutStockGuard.php').read_bytes()),(init,subprocess.check_output(['git','show','HEAD:'+init]))]:
    target=out/'payload'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(name,target)
    entries.append({'path':name,'before':hashlib.sha256(old).hexdigest(),'after':hashlib.sha256(target.read_bytes()).hexdigest()})
for name in ['fix-simulated-checkout-runtime.php','probe-simulated-checkout.php']:
    subprocess.run(['php','-l','scripts/'+name],check=True)
    shutil.copyfile('scripts/'+name,out/name)
(out/'manifest.json').write_text(json.dumps(entries))
PY
if [[ ${1:-} == --prepare-only ]]; then
 printf 'Paquete preparado: %s\n' "$package"
 exit 0
fi
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-simulated-fix.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-simulated-fix\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" -r "$package/." "ubuntu@3.211.103.160:$stage/"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
stage=$1
python3 - "$stage" <<'PY'
import hashlib,json,pathlib,sys
stage=pathlib.Path(sys.argv[1])
for item in json.loads((stage/'manifest.json').read_text()):
    current=hashlib.sha256(pathlib.Path(item['path']).read_bytes()).hexdigest()
    payload=hashlib.sha256((stage/'payload'/item['path']).read_bytes()).hexdigest()
    if current not in [item['before'],item['after']] or payload!=item['after']:
        raise SystemExit('El archivo difiere de la versión revisada: '+item['path']+'. No se modificó AWS.')
PY
backup=$(mktemp -d /opt/balto-veterinaria/backups/simulated-checkout-fix-XXXXXXXX)
old_image=$(docker inspect "$(docker compose ps -q drupal)" --format '{{.Image}}')
docker image tag "$old_image" "balto-drupal:before-$(basename "$backup")"
for file in drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php scripts/prepare-automatic-payments.php; do
 mkdir -p "$backup/$(dirname "$file")"
 cp -p "$file" "$backup/$file"
done
flow=$(docker compose exec -T drupal drush php:eval '$o=\Drupal::entityTypeManager()->getStorage("commerce_order")->load(71);if(!$o)throw new \RuntimeException("Falta pedido 71");echo $o->get("checkout_flow")->target_id;' </dev/null)
[[ $flow =~ ^[a-zA-Z0-9_]+$ ]] || exit 1
docker compose exec -T drupal drush config:get "commerce_checkout.commerce_checkout_flow.$flow" --format=yaml > "$backup/checkout-flow.yml" </dev/null
printf 'Respaldo: %s\n' "$backup"
rollback_build() {
 result=$?
 trap - EXIT
 if ((result)); then
  echo "Falló la construcción; restaurando archivos e imagen anteriores: $backup" >&2
  for file in drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php scripts/prepare-automatic-payments.php; do cp -p "$backup/$file" "$file"; done
  docker image tag "$old_image" balto-drupal:local
  docker compose up -d --no-deps --force-recreate drupal </dev/null || true
 fi
 exit "$result"
}
trap rollback_build EXIT
cp -p "$stage/payload/drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php" drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php
cp -p "$stage/payload/scripts/prepare-automatic-payments.php" scripts/prepare-automatic-payments.php
chmod 644 drupal/web/modules/custom/vet_api/src/Service/CheckoutStockGuard.php scripts/prepare-automatic-payments.php
docker compose build drupal </dev/null
docker compose up -d --no-deps drupal </dev/null
docker compose exec -T drupal drush cr </dev/null
trap - EXIT
# Desde aquí, conservar las correcciones y el diagnóstico si falla la prueba.
target="/tmp/$(basename "$stage")"
cleanup() { docker compose exec -T drupal rm -f "$target-fix.php" "$target-probe.php" </dev/null || true; }
trap cleanup EXIT
docker compose cp "$stage/fix-simulated-checkout-runtime.php" "drupal:$target-fix.php" </dev/null
docker compose cp "$stage/probe-simulated-checkout.php" "drupal:$target-probe.php" </dev/null
docker compose exec -T drupal drush php:script "$target-fix.php" </dev/null
docker compose exec -T drupal drush cr </dev/null
set +e
docker compose exec -T drupal drush php:script "$target-probe.php" </dev/null > "$backup/probe-result.txt" 2>&1
result=$?
set -e
cat "$backup/probe-result.txt"
if ((result));then
 echo "La prueba todavía requiere revisión. Diagnóstico conservado en $backup/probe-result.txt" >&2
 exit "$result"
fi
printf 'Corrección aplicada y checkout simulado verificado con prueba revertida. Respaldo: %s\n' "$backup"
REMOTE
