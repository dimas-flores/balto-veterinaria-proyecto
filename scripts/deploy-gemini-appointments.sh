#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
node tests/chat-gemini-appointments.cjs
node tests/chat-workflow-structure.cjs
payload=$(mktemp /tmp/balto-gemini-fix.XXXXXXXX)
trap 'rm -f "$payload"' EXIT
python3 - "$payload" <<'PY'
import json,pathlib,subprocess,sys
flow=json.loads(pathlib.Path('n8n/workflows/chatbot.json').read_text())
nodes={n['name']:n for n in flow['nodes']}
entries=[]
for name,path,keys in [
 ('Gemini principal','n8n/code/gemini-prompt.txt',['options','systemMessage']),
 ('Revisar qué pide el cliente','n8n/code/gemini-validate.js',['jsCode']),
]:
    old=subprocess.check_output(['git','show','HEAD:'+path]).decode()
    if name=='Gemini principal':old=old.strip()
    new=nodes[name]['parameters']
    for key in keys:new=new[key]
    entries.append({'node':name,'keys':keys,'before':old,'after':new})
pathlib.Path(sys.argv[1]).write_text(json.dumps(entries))
PY
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-gemini-fix.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-gemini-fix\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" "$payload" "ubuntu@3.211.103.160:$stage/changes.json"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
python3 - "$1/changes.json" <<'PY'
import json,pathlib,shutil,sys,tempfile
path=pathlib.Path('n8n/workflows/chatbot.json');flow=json.loads(path.read_text());nodes={n['name']:n for n in flow['nodes']}
changes=json.loads(pathlib.Path(sys.argv[1]).read_text())
for entry in changes:
    target=nodes[entry['node']]['parameters']
    for key in entry['keys'][:-1]:target=target[key]
    if target[entry['keys'][-1]] not in [entry['before'],entry['after']]:
        raise SystemExit('El nodo '+entry['node']+' tiene cambios distintos en AWS. No se modificó el flujo.')
backup=pathlib.Path(tempfile.mkdtemp(prefix='gemini-appointments-',dir='backups'))
shutil.copy2(path,backup/'chatbot.json')
for entry in changes:
    target=nodes[entry['node']]['parameters']
    for key in entry['keys'][:-1]:target=target[key]
    target[entry['keys'][-1]]=entry['after']
path.write_text(json.dumps(flow,ensure_ascii=False,indent=2)+'\n')
print('Respaldo:',backup.resolve())
PY
docker compose restart n8n </dev/null
for attempt in $(seq 1 90); do
 if curl -fsS --max-time 3 http://localhost:5678/healthz >/dev/null 2>&1; then break; fi
 if ((attempt % 10 == 0)); then echo 'Esperando el arranque de n8n…'; fi
 sleep 3
done
python3 - <<'PY'
import json,time,urllib.request,urllib.error
site='https://balto.mijaelflores.dev'
for attempt in range(8):
    request=urllib.request.Request(site+'/webhook/chat',data=json.dumps({'message':'me ayudas a programar una visita para mi mascota','noAi':False,'conversation':[]}).encode(),headers={'Content-Type':'application/json','Origin':site})
    try:
        with urllib.request.urlopen(request,timeout=65) as response:result=json.load(response)
        break
    except urllib.error.HTTPError as error:
        if error.code not in [404,502,503] or attempt==7:raise
        time.sleep(3)
else:raise SystemExit('El chat no está disponible. Revisar los registros de n8n.')
print('Intención:',result.get('intent'),'· motor:',result.get('engine'))
if result.get('intent')!='appointment' or result.get('engine')!='gemini':
    raise SystemExit('La consulta todavía requiere revisión. Se conserva el respaldo indicado arriba.')
print('OK: Gemini interpreta programar una visita como cita. No se creó ninguna reserva.')
PY
REMOTE
