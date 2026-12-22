#!/usr/bin/env bash
# Ejecutar en el equipo local, no dentro de AWS.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
stage_dir=$(mktemp -d /tmp/balto-telegram-domain.XXXXXXXX)
python3 - "$stage_dir" <<'PY'
import pathlib,sys,hashlib,shutil
stage=pathlib.Path(sys.argv[1]);root=pathlib.Path.home()/'.local/share/balto-dev/aws-inspection'
copies=list(root.glob('telegram-domain-*/Caddyfile'))
if not copies:raise SystemExit('Primero ejecuta bash scripts/inspect-telegram-domain.sh')
snapshot=max(copies,key=lambda p:p.stat().st_mtime)
(stage/'expected-caddy.sha256').write_text(hashlib.sha256(snapshot.read_bytes()).hexdigest())
for name in ['telegram-domain-config.py','register-telegram-webhook.cjs','migrate-telegram-domain-remote.sh']:shutil.copyfile('scripts/'+name,stage/name)
PY
if [[ ${1:-} == --prepare-only ]];then echo "Paquete preparado: $stage_dir";exit 0;fi
options=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
remote_dir=$(ssh "${options[@]}" ubuntu@3.211.103.160 'umask 077;mktemp -d /tmp/balto-telegram-domain.XXXXXXXX')
[[ $remote_dir =~ ^/tmp/balto-telegram-domain\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${options[@]}" -r "$stage_dir/." "ubuntu@3.211.103.160:$remote_dir/"
ssh "${options[@]}" ubuntu@3.211.103.160 "sudo bash '$remote_dir/migrate-telegram-domain-remote.sh'"
