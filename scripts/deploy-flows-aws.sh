#!/usr/bin/env bash
# Ejecutar en el equipo local. Solo despliega los flujos y su consulta de API.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
node tests/chat-workflow-structure.cjs
node tests/admin-workflow-structure.cjs
bundle_dir=$(mktemp -d /tmp/balto-flows-package.XXXXXXXX)
python3 - "$bundle_dir" <<'PY'
import hashlib,json,pathlib,sys,shutil
out=pathlib.Path(sys.argv[1]);snapshots=list((pathlib.Path.home()/'.local/share/balto-dev/aws-inspection').glob('snapshot-*'))
if not snapshots:raise SystemExit('Primero ejecuta bash scripts/inspect-aws-flows.sh')
snapshot=max(snapshots,key=lambda p:p.stat().st_mtime)
reviewed=['drupal/web/modules/custom/vet_api/src/Controller/ApiController.php','drupal/web/modules/custom/vet_api/vet_api.routing.yml','scripts/n8n-start.sh','scripts/n8n-prepare.cjs','drupal/Dockerfile']
files=reviewed[:4]+['n8n/workflows/chatbot.json','n8n/workflows/chat-datos.json','n8n/workflows/chat-errores.json','n8n/workflows/admin-telegram.json','tests/chat-compact-drupal.php']
digest=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
manifest={'expected':{name:digest(snapshot/name) for name in reviewed},'payload':{}}
# El flujo unificado parte de estas fuentes: abortar si AWS tiene cambios distintos.
for name in ['n8n/workflows/bot.json','n8n/workflows/pedidos.json']:manifest['expected'][name]=digest(pathlib.Path(name))
for name in files:
 target=out/'payload'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(name,target);manifest['payload'][name]=digest(target)
(out/'manifest.json').write_text(json.dumps(manifest,indent=2))
shutil.copyfile('scripts/apply-flows-aws-remote.sh',out/'apply.sh')
PY
if [[ ${1:-} == --prepare-only ]]; then
  printf 'Paquete preparado sin conectar a AWS: %s\n' "$bundle_dir"
  exit 0
fi
ssh_opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
remote_dir=$(ssh "${ssh_opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-flow-deploy.XXXXXXXX')
[[ $remote_dir =~ ^/tmp/balto-flow-deploy\.[a-zA-Z0-9]+$ ]] || { echo 'Ruta de staging inesperada.' >&2; exit 1; }
scp "${ssh_opts[@]}" -r "$bundle_dir/." "ubuntu@3.211.103.160:$remote_dir/"
ssh "${ssh_opts[@]}" ubuntu@3.211.103.160 "sudo bash '$remote_dir/apply.sh'"
printf 'Paquete local conservado: %s\n' "$bundle_dir"
