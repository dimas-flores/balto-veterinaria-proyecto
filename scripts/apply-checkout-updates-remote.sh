#!/usr/bin/env bash
set -euo pipefail
umask 077
stage=$(cd "$(dirname "$0")" && pwd)
cd /opt/balto-veterinaria
# Comprobar todos los archivos antes de cambiar el servidor.
python3 - "$stage" <<'PY'
import hashlib,json,pathlib,subprocess,sys
stage=pathlib.Path(sys.argv[1]);manifest=json.loads((stage/'manifest.json').read_text())
for entry in manifest['patches']:
    path=pathlib.Path(entry['path'])
    if path.exists() and hashlib.sha256(path.read_bytes()).hexdigest()==entry['sha256']: continue
    if not path.exists() or hashlib.sha256(path.read_bytes()).hexdigest()!=entry['expected_sha256']:
        raise SystemExit('El archivo cambió desde la inspección: '+entry['path']+'. No se modificó AWS.')
    result=subprocess.run(['git','apply','--check',str(stage/entry['patch'])],capture_output=True,text=True)
    if result.returncode:
        raise SystemExit('AWS tiene cambios distintos en '+entry['path']+'. No se modificó el servidor.\n'+result.stderr)
for entry in manifest['assets']:
    path=pathlib.Path(entry['path'])
    if path.exists() and hashlib.sha256(path.read_bytes()).hexdigest()!=entry['sha256']:
        raise SystemExit('El QR de AWS es diferente. No se reemplazará sin revisarlo.')
print('Archivos de AWS compatibles con los cambios revisados.')
PY
backup=$(mktemp -d /opt/balto-veterinaria/backups/checkout-update-XXXXXXXX)
old_image=$(docker inspect "$(docker compose ps -q drupal)" --format '{{.Image}}')
docker image tag "$old_image" "balto-drupal:before-$(basename "$backup")"
python3 - "$stage" "$backup" <<'PY'
import json,pathlib,shutil,sys
stage,backup=map(pathlib.Path,sys.argv[1:]);manifest=json.loads((stage/'manifest.json').read_text());states=[]
for entry in manifest['patches']+manifest['assets']:
    path=pathlib.Path(entry['path']);states.append({'path':str(path),'existed':path.exists()})
    if path.exists():
        dest=backup/path;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest)
(backup/'restore.json').write_text(json.dumps(states))
PY
rollback() {
 result=$?
 trap - EXIT
 if ((result)); then
  printf 'Falló el despliegue; restaurando desde %s\n' "$backup" >&2
  python3 - "$backup" <<'PY'
import json,pathlib,shutil,sys
backup=pathlib.Path(sys.argv[1])
for item in json.loads((backup/'restore.json').read_text()):
    path=pathlib.Path(item['path'])
    if item['existed']: shutil.copy2(backup/path,path)
    else: path.unlink(missing_ok=True)
PY
  docker image tag "$old_image" balto-drupal:local
  docker compose up -d --no-deps --force-recreate drupal </dev/null || true
  docker compose exec -T drupal drush cr </dev/null || true
 fi
 exit "$result"
}
trap rollback EXIT
python3 - "$stage" <<'PY'
import hashlib,json,pathlib,shutil,subprocess,sys
stage=pathlib.Path(sys.argv[1]);manifest=json.loads((stage/'manifest.json').read_text())
for entry in manifest['patches']:
    path=pathlib.Path(entry['path'])
    if hashlib.sha256(path.read_bytes()).hexdigest()!=entry['sha256']:
        subprocess.run(['git','apply',str(stage/entry['patch'])],check=True)
    if hashlib.sha256(path.read_bytes()).hexdigest()!=entry['sha256']:
        # Una aplicación con contexto conservó cambios adicionales: no borrar esos cambios.
        print('Conservados cambios adicionales del servidor en',path)
    # git apply puede recrear el archivo con 0600 debido al umask del despliegue.
    # Apache necesita leer este código PHP público, sin permisos de escritura.
    path.chmod(0o644)
for entry in manifest['assets']:
    path=pathlib.Path(entry['path']);path.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(stage/entry['file'],path)
    path.chmod(0o644)
PY
docker compose build drupal </dev/null
docker compose up -d --no-deps drupal </dev/null
docker compose exec -T drupal php -l web/modules/custom/balto_payments/src/PluginForm/MercadoPagoLiveForm.php </dev/null
docker compose exec -T drupal php -l web/modules/custom/vet_api/src/Plugin/Commerce/CheckoutPane/OrderConfirmation.php </dev/null
docker compose exec -T drupal drush cr </dev/null
curl -fsS --retry 5 --retry-delay 3 --retry-connrefused --max-time 20 https://balto.mijaelflores.dev/ -o /dev/null
curl -fsS --max-time 20 https://balto.mijaelflores.dev/modules/custom/vet_api/img/qr-yape.png -o "$backup/public-qr.png"
cmp drupal/web/modules/custom/vet_api/img/qr-yape.png "$backup/public-qr.png"
python3 - <<'PY'
import json,urllib.request
request=urllib.request.Request('https://balto.mijaelflores.dev/webhook/chat',data=json.dumps({'message':'hola','noAi':True}).encode(),headers={'Content-Type':'application/json'})
with urllib.request.urlopen(request,timeout=30) as response: body=json.load(response)
if not body.get('reply'): raise SystemExit('El chat no devolvió una respuesta válida.')
print('OK: web accesible, QR publicado y chat responde. No se realizaron pagos.')
PY
printf 'Despliegue terminado. Respaldo: %s\n' "$backup"
