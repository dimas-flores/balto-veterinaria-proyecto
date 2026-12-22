#!/usr/bin/env bash
# Parche mínimo en AWS: conserva el resto del JavaScript del servidor.
set -euo pipefail
ssh -F /dev/null -i "$HOME/.ssh/balto-ec2-recovery" -o BatchMode=yes -o ConnectTimeout=10 ubuntu@3.211.103.160 'sudo bash -s' <<'REMOTE'
set -euo pipefail
umask 077
cd /opt/balto-veterinaria
js=drupal/web/themes/custom/vet_theme/js/chat.js
library=drupal/web/themes/custom/vet_theme/vet_theme.libraries.yml
backup_dir=$(mktemp -d /opt/balto-veterinaria/backups/chat-url-XXXXXXXX)
cp -p "$js" "$backup_dir/chat.js"
cp -p "$library" "$backup_dir/vet_theme.libraries.yml"
old_image=$(docker inspect "$(docker compose ps -q drupal)" --format '{{.Image}}')
changed=0
rollback() {
 result=$?
 trap - EXIT INT TERM
 if ((result && changed));then
  echo "El parche falló. Restaurando desde $backup_dir" >&2
  set +e
  cp -p "$backup_dir/chat.js" "$js"
  cp -p "$backup_dir/vet_theme.libraries.yml" "$library"
  docker image tag "$old_image" balto-drupal:local
  docker compose up -d --no-deps --force-recreate drupal </dev/null
  docker compose exec -T drupal drush cr </dev/null
 fi
 exit "$result"
}
trap rollback EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
changed=1
python3 - <<'PY'
from pathlib import Path
import re
p=Path('drupal/web/themes/custom/vet_theme/js/chat.js')
s=p.read_text()
old='const url = new URL(drupalSettings.baltoChat?.webhookUrl);'
new='const url = new URL(drupalSettings.baltoChat?.webhookUrl, window.location.origin);'
if s.count(old)==1:s=s.replace(old,new)
elif s.count(new)!=1:raise SystemExit('El JavaScript del servidor difiere. No se aplicará un reemplazo a ciegas.')
p.write_text(s)
p=Path('drupal/web/themes/custom/vet_theme/vet_theme.libraries.yml')
s=p.read_text()
match=re.search(r'^global:\n(?:(?:[ \t].*|)\n)*',s,re.M)
if not match:raise SystemExit('No se encontró la biblioteca global')
section=match.group()
def bump(m):
 version=m.group(2).split('#',1)[0].strip().strip('"\'')
 if not version.endswith('.chat-url-fix'):version+='.chat-url-fix'
 return m.group(1)+version
section,count=re.subn(r'^(  version:\s*)([^\r\n]+)$',bump,section,count=1,flags=re.M)
if count!=1:raise SystemExit('No se encontró una versión para invalidar la caché')
s=s[:match.start()]+section+s[match.end():]
p.write_text(s)
print('Corregida la URL relativa y actualizada la versión del recurso.')
PY
docker compose build drupal </dev/null
docker compose up -d --no-deps drupal </dev/null
docker compose exec -T drupal drush cr </dev/null
curl -fsS --max-time 20 'https://balto.mijaelflores.dev/themes/custom/vet_theme/js/chat.js?chat-url-fix=1' > "$backup_dir/public-chat.js"
python3 - "$backup_dir/public-chat.js" <<'PY'
from pathlib import Path
import sys
s=Path(sys.argv[1]).read_text()
assert 'new URL(drupalSettings.baltoChat?.webhookUrl, window.location.origin)' in s,'No se está sirviendo el JavaScript corregido'
print('OK: el dominio público sirve el JavaScript corregido.')
PY
printf 'Parche aplicado. Respaldo: %s\n' "$backup_dir"
printf 'Recarga la web con Ctrl+Shift+R y prueba hola en el chat.\n'
REMOTE
