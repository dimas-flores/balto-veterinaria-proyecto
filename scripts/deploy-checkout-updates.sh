#!/usr/bin/env bash
# Despliega solo los cambios revisados de Yape y el detalle de Mercado Pago.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
php tests/checkout-local-changes.php
php tests/mercado-pago-live-unit.php
package=$(mktemp -d /tmp/balto-checkout-package.XXXXXXXX)
python3 - "$package" <<'PY'
import difflib,hashlib,json,pathlib,shutil,subprocess,sys
out=pathlib.Path(sys.argv[1]); manifest={'patches':[],'assets':[]}
# Esta es la copia de AWS comparada antes de preparar estas correcciones.
snapshot=pathlib.Path.home()/'.local/share/balto-dev/aws-inspection/checkout-lCy9chok'
if not snapshot.is_dir():
    raise SystemExit('Falta la inspección de AWS revisada: '+str(snapshot))
files=[
 'drupal/web/modules/custom/balto_payments/src/PluginForm/MercadoPagoLiveForm.php',
 'drupal/web/modules/custom/vet_api/src/Plugin/Commerce/CheckoutPane/OrderConfirmation.php',
]
for i,name in enumerate(files):
    subprocess.run(['php','-l',name],check=True)
    baseline=(snapshot/name).read_bytes()
    current=pathlib.Path(name).read_bytes()
    patch=''.join(difflib.unified_diff(baseline.decode().splitlines(keepends=True),current.decode().splitlines(keepends=True),fromfile='a/'+name,tofile='b/'+name)).encode()
    if not patch: continue
    patchname=f'{i}.patch';(out/patchname).write_bytes(patch)
    manifest['patches'].append({'path':name,'patch':patchname,'sha256':hashlib.sha256(current).hexdigest(),'expected_sha256':hashlib.sha256(baseline).hexdigest()})
name='drupal/web/modules/custom/vet_api/img/qr-yape.png'
shutil.copyfile(name,out/'qr-yape.png')
manifest['assets'].append({'path':name,'file':'qr-yape.png','sha256':hashlib.sha256(pathlib.Path(name).read_bytes()).hexdigest()})
(out/'manifest.json').write_text(json.dumps(manifest,indent=2))
shutil.copyfile('scripts/apply-checkout-updates-remote.sh',out/'apply.sh')
PY
if [[ ${1:-} == --prepare-only ]]; then
 printf 'Paquete revisado preparado: %s\n' "$package"
 exit 0
fi
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-checkout-deploy.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-checkout-deploy\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" -r "$package/." "ubuntu@3.211.103.160:$stage/"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash '$stage/apply.sh'"
