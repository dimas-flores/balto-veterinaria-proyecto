#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
node tests/chat-complaints.cjs
node tests/chat-reservations.cjs
node tests/chat-workflow-structure.cjs
package=$(mktemp -d /tmp/balto-complaints.XXXXXXXX)
python3 - "$package" <<'PY'
import json,pathlib,shutil,sys
out=pathlib.Path(sys.argv[1])
baseline=pathlib.Path.home()/'.local/share/balto-dev/review-baselines/before-complaints.json'
before={n['name']:n for n in json.loads(baseline.read_text())['nodes']}
after={n['name']:n for n in json.loads(pathlib.Path('n8n/workflows/chatbot.json').read_text())['nodes']}
payload=[]
for name,keys in [
 ('¿Qué pregunta el cliente?',['jsCode']),
 ('Revisar qué pide el cliente',['jsCode']),
 ('Asistente BALTO · Preparar respuesta',['jsCode']),
 ('Gemini principal',['options','systemMessage']),
]:
    old,new=before[name]['parameters'],after[name]['parameters']
    for key in keys:old,new=old[key],new[key]
    payload.append({'node':name,'keys':keys,'before':old,'after':new})
(out/'changes.json').write_text(json.dumps(payload))
shutil.copyfile('scripts/apply-chat-complaints.py',out/'apply.py')
PY
if [[ ${1:-} == --prepare-only ]];then
 printf 'Paquete preparado: %s\n' "$package"
 exit 0
fi
opts=(-F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10)
stage=$(ssh "${opts[@]}" ubuntu@3.211.103.160 'umask 077; mktemp -d /tmp/balto-complaint-deploy.XXXXXXXX')
[[ $stage =~ ^/tmp/balto-complaint-deploy\.[a-zA-Z0-9]+$ ]] || exit 1
scp "${opts[@]}" -r "$package/." "ubuntu@3.211.103.160:$stage/"
ssh "${opts[@]}" ubuntu@3.211.103.160 "sudo bash -s -- '$stage'" <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
python3 "$1/apply.py" "$1/changes.json"
docker compose restart n8n </dev/null
python3 - <<'PY'
import json,time,urllib.request,urllib.error
site='https://balto.mijaelflores.dev'
def ask(message,no_ai=True):
    request=urllib.request.Request(site+'/webhook/chat',data=json.dumps({'message':message,'noAi':no_ai,'conversation':[]}).encode(),headers={'Content-Type':'application/json','Origin':site})
    with urllib.request.urlopen(request,timeout=35) as response:return json.load(response)
for attempt in range(90):
    try:
        if ask('me vendieron alimento vencido').get('intent')=='complaint':break
    except (OSError,ValueError):pass
    if attempt%10==0:print('Esperando que n8n importe la regla de reclamos…',flush=True)
    time.sleep(3)
else:raise SystemExit('No se confirmó la regla. Revisar docker compose logs --tail=80 n8n; el respaldo está indicado arriba.')
for text,no_ai,expected in [
 ('tengo una queja sobre el alimento',True,'complaint'),
 ('quiero una devolucion de Dog Chow',False,'complaint'),
 ('necesito un cambio de alimento',True,'complaint'),
 ('quiero programar una visita',True,'appointment'),
 ('cuanto cuesta Dog Chow',True,'product'),
]:
    result=ask(text,no_ai)
    if result.get('intent')!=expected:raise SystemExit('Revisar intención de: '+text)
    if expected=='complaint':
        reply=result.get('reply','')
        if '986 866036' not in reply or 'pedido' not in reply or any(word in reply.lower() for word in ['especie','tamaño','perro','gato']):
            raise SystemExit('Revisar respuesta de reclamo.')
    print('OK:',text,'→',expected,flush=True)
print('Reclamos corregidos en AWS. No se crearon pedidos, devoluciones ni reembolsos.')
PY
REMOTE
