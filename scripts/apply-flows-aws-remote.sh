#!/usr/bin/env bash
# Invocado por deploy-flows-aws.sh desde su paquete privado de staging.
set -euo pipefail
umask 077
stage_dir=$(cd "$(dirname "$0")" && pwd)
project_dir=/opt/balto-veterinaria
cd "$project_dir"
[[ $EUID -eq 0 ]] || { echo 'Se requiere sudo para aplicar el paquete.' >&2; exit 1; }
python3 - "$stage_dir" <<'PY'
import hashlib,json,pathlib,sys
stage=pathlib.Path(sys.argv[1]); root=pathlib.Path('/opt/balto-veterinaria')
manifest=json.loads((stage/'manifest.json').read_text())
for path, digest in manifest['expected'].items():
 p=root/path
 if not p.is_file() or hashlib.sha256(p.read_bytes()).hexdigest()!=digest:
  raise SystemExit('Se detuvo antes de modificar nada: cambió '+path+'. Repetir inspección.')
for path,digest in manifest['payload'].items():
 p=stage/'payload'/path
 if path.startswith('/') or '..' in pathlib.PurePosixPath(path).parts:raise SystemExit('Ruta inválida')
 if hashlib.sha256(p.read_bytes()).hexdigest()!=digest:raise SystemExit('Paquete incompleto: '+path)
print('Código de AWS comprobado contra la inspección; paquete válido.')
PY
[[ $(df -Pk . | awk 'NR==2 {print $4}') -gt 2097152 ]] || { echo 'Faltan 2 GiB libres para construir y respaldar.' >&2; exit 1; }
mkdir -p "$project_dir/backups"
backup_dir=$(mktemp -d "$project_dir/backups/flows-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")
rollback_tag="balto-drupal:before-flows-$(date -u +%Y%m%d%H%M%S)"
old_image=$(docker inspect "$(docker compose ps -q drupal)" --format '{{.Image}}')
docker image tag "$old_image" "$rollback_tag"
cp "$stage_dir/manifest.json" "$backup_dir/manifest.json"
exec > >(tee -a "$backup_dir/deploy.log") 2>&1
python3 - "$stage_dir" "$backup_dir" <<'PY'
import json,pathlib,sys,tarfile
stage,backup=map(pathlib.Path,sys.argv[1:]); manifest=json.loads((stage/'manifest.json').read_text());missing=[]
with tarfile.open(backup/'source.tar.gz','w:gz') as archive:
 for name in manifest['payload']:
  if pathlib.Path(name).is_file():archive.add(name,arcname=name)
  else:missing.append(name)
(backup/'new-files.json').write_text(json.dumps(missing))
PY
changed=0
n8n_snapshot=0
rollback() {
  result=$?
  trap - EXIT INT TERM
  if ((result && changed)); then
    echo "Falló la actualización. Restaurando desde $backup_dir" >&2
    set +e
    docker compose logs --no-color --tail=400 n8n > "$backup_dir/n8n-failed-start.log" 2>&1
    docker compose ps > "$backup_dir/services-before-rollback.txt" 2>&1
    docker compose stop n8n
    tar -xzf "$backup_dir/source.tar.gz" -C "$project_dir"
    python3 - "$backup_dir/new-files.json" <<'PY'
import json,pathlib,sys
for name in json.loads(pathlib.Path(sys.argv[1]).read_text()):pathlib.Path(name).unlink(missing_ok=True)
PY
    docker image tag "$rollback_tag" balto-drupal:local
    docker compose up -d --no-deps --force-recreate drupal
    if ((n8n_snapshot)); then
      docker compose run --rm --no-deps -T --entrypoint sh n8n -c 'find /home/node/.n8n -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +; tar -xzf - -C /home/node/.n8n' < "$backup_dir/n8n-data.tar.gz"
    fi
    docker compose up -d --no-deps --force-recreate n8n
    docker compose exec -T drupal drush cr
    echo "Revisa los servicios con docker compose ps. Respaldo: $backup_dir" >&2
  fi
  exit "$result"
}
trap rollback EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
changed=1
python3 - "$stage_dir" <<'PY'
import json,pathlib,sys
stage=pathlib.Path(sys.argv[1]); manifest=json.loads((stage/'manifest.json').read_text())
for name in manifest['payload']:
 p=pathlib.Path(name);p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes((stage/'payload'/name).read_bytes());p.chmod(0o644)
PY
echo 'Construyendo Drupal con el código del servidor y la nueva consulta del chat…'
docker compose build drupal
docker compose up -d --no-deps drupal
docker compose exec -T drupal drush cr
docker compose cp tests/chat-compact-drupal.php drupal:/tmp/chat-compact-drupal.php
docker compose exec -T drupal drush php:script /tmp/chat-compact-drupal.php
echo 'Guardando los datos de n8n con el servicio detenido…'
docker compose stop n8n
docker compose run --rm --no-deps -T --entrypoint tar n8n -czf - -C /home/node/.n8n . > "$backup_dir/n8n-data.tar.gz"
gzip -t "$backup_dir/n8n-data.tar.gz"
n8n_snapshot=1
echo 'Actualizando n8n; el arranque importa y publica los tres flujos…'
docker compose up -d --no-deps --force-recreate n8n
ready=0
for attempt in $(seq 1 200); do
  if curl -fsS --max-time 2 http://127.0.0.1:5678/healthz >/dev/null 2>&1; then ready=1;break;fi
  if ((attempt % 10 == 0)); then
    restarts=$(docker inspect "$(docker compose ps -q n8n)" --format '{{.RestartCount}}')
    if ((restarts >= 3)); then echo 'n8n reinicia repetidamente; se guardarán los registros y se restaurará.' >&2;exit 1;fi
  fi
  if ((attempt % 10 == 0)); then echo "Importando/publicando flujos; esperando editor: intento $attempt de 200…";fi
  sleep 3
done
((ready)) || { docker compose logs --tail=35 n8n; exit 1; }
docker compose logs --no-color --tail=200 n8n > "$backup_dir/n8n-start.log"
echo 'Comprobando una respuesta real del chat sin IA…'
chat_origin=$(docker compose exec -T n8n node -e 'console.log((process.env.CHAT_ALLOWED_ORIGIN||"").split(",")[0].trim())')
chat_ok=0
for chat_attempt in $(seq 1 5); do
  chat_status=$(curl -sS --max-time 35 -o "$backup_dir/chat-check.json" -w '%{http_code}' -H "Origin: $chat_origin" -H 'Content-Type: application/json' --data '{"message":"hola","noAi":true}' http://127.0.0.1:5678/webhook/chat) || chat_status=000
  if [[ $chat_status == 200 ]] && python3 - "$backup_dir/chat-check.json" <<'PYCHAT'
import json,pathlib,sys
body=json.loads(pathlib.Path(sys.argv[1]).read_text())
if body.get('intent')!='greeting' or not body.get('reply'):raise SystemExit(1)
PYCHAT
  then chat_ok=1;break;fi
  echo 'Esperando registro del webhook del chat…'
  sleep 3
done
((chat_ok)) || { echo "El chat no superó la comprobación (HTTP $chat_status)." >&2;exit 1; }
echo 'OK: el chat publicado respondió al saludo.'
docker compose exec -T n8n n8n list:workflow --active=true
docker compose ps
printf 'Despliegue terminado. Respaldo privado: %s\n' "$backup_dir"
printf 'Imagen anterior: %s\n' "$rollback_tag"
