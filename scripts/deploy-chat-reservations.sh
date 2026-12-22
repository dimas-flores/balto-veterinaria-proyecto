#!/usr/bin/env bash
# Ejecutar desde el equipo con acceso SSH a AWS.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
node tests/chat-reservations.cjs
node tests/chat-workflow-structure.cjs
ssh_options=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
remote_dir=$(ssh "${ssh_options[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-chat-fix.XXXXXXXX')
[[ $remote_dir =~ ^/tmp/balto-chat-fix\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${ssh_options[@]}" n8n/code/detect.js "ubuntu@3.211.103.160:$remote_dir/detect.js"
ssh "${ssh_options[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$remote_dir'" <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
python3 - "$1/detect.js" <<'PY'
import datetime, json, pathlib, re, shutil, sys
root = pathlib.Path.cwd()
workflow = root/'n8n/workflows/chatbot.json'
flow = json.loads(workflow.read_text())
matches = [n for n in flow['nodes'] if n['name'] == '¿Qué pregunta el cliente?']
if len(matches) != 1:
    raise SystemExit('No se encontró un único clasificador; no se modificó el flujo.')
old = matches[0]['parameters']['jsCode']
source = pathlib.Path(sys.argv[1]).read_text()
# Conservar la configuración de origen del servidor.
pattern = r'^const allowedOrigins = .*?$'
origin = re.search(pattern, old, re.M)
if not origin:
    raise SystemExit('Configuración de origen inesperada; no se modificó el flujo.')
updated, count = re.subn(pattern, lambda _: origin.group(), source, count=1, flags=re.M)
if count != 1:
    raise SystemExit('Clasificador inesperado.')
backup = root/'backups'/('chat-reservations-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%S%fZ'))
backup.mkdir(parents=True, mode=0o700)
shutil.copy2(workflow, backup/'chatbot.json')
code = root/'n8n/code/detect.js'
if code.exists():
    shutil.copy2(code, backup/'detect.js')
matches[0]['parameters']['jsCode'] = updated
workflow.write_text(json.dumps(flow, ensure_ascii=False, indent=2)+'\n')
code.write_text(source)
print('Respaldo:', backup)
PY
docker compose restart n8n </dev/null
python3 - <<'PY'
import json, time, urllib.request
url='https://balto.mijaelflores.dev/webhook/chat'
for attempt in range(90):
    try:
        request=urllib.request.Request(url, data=json.dumps({'message':'me ayudas a programar una visita para mi mascota','noAi':True}).encode(), headers={'Content-Type':'application/json'})
        with urllib.request.urlopen(request, timeout=10) as response:
            result=json.load(response)
        if result.get('intent') == 'appointment':
            print('OK: el chat público reconoce «programar una visita» como cita sin depender de Gemini.')
            break
    except Exception:
        pass
    if attempt % 10 == 0:
        print('Esperando que n8n importe la corrección…', flush=True)
    time.sleep(3)
else:
    raise SystemExit('No se pudo confirmar la corrección. Revisa docker compose logs --tail=80 n8n. El respaldo está indicado arriba.')
PY
REMOTE
