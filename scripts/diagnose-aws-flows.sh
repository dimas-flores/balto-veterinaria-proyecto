#!/usr/bin/env bash
# Solo lectura; no reinicia servicios ni modifica flujos.
set -euo pipefail
umask 077
root_dir="$HOME/.local/share/balto-dev/aws-inspection"
mkdir -p "$root_dir"
output_dir=$(mktemp -d "$root_dir/diagnostic-XXXXXXXX")
ssh -F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10 ubuntu@3.211.103.160 'bash -s' > "$output_dir/status.txt" <<'REMOTE'
set -eu
cd /opt/balto-veterinaria
uptime
free -m
df -h /
sudo docker compose ps
sudo docker inspect "$(sudo docker compose ps -q n8n)" --format 'Estado={{.State.Status}} Reinicios={{.RestartCount}} Inicio={{.State.StartedAt}}'
if command -v curl >/dev/null; then
 curl -sS --max-time 5 -o /dev/null -w 'Salud n8n HTTP %{http_code}\n' http://127.0.0.1:5678/healthz || true
fi
sudo docker compose logs --tail=70 n8n
python3 - <<'PYREMOTE'
import subprocess
script = """import pathlib
root=pathlib.Path('/opt/balto-veterinaria/backups')
logs=list(root.glob('flows-*/n8n-failed-start.log'))
if logs:
 p=max(logs,key=lambda p:p.stat().st_mtime)
 print('\\nREGISTRO DEL ARRANQUE FALLIDO: '+str(p))
 print(p.read_text()[-60000:])
else:print('No se encontró registro de un arranque fallido.')
"""
subprocess.run(['sudo','python3','-c',script],check=True)
PYREMOTE
REMOTE
printf 'Diagnóstico guardado en: %s/status.txt\n' "$output_dir"
printf 'No se modificó AWS.\n'
