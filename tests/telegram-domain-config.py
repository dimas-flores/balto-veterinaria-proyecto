"""Pruebas sin red de las modificaciones del dominio."""
import importlib.util
from pathlib import Path
spec=importlib.util.spec_from_file_location('migration',Path(__file__).resolve().parents[1]/'scripts/telegram-domain-config.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
root=Path.home()/'.local/share/balto-dev/aws-inspection'
original=max(root.glob('telegram-domain-*/Caddyfile'),key=lambda p:p.stat().st_mtime).read_text()
updated=m.migrate_caddy(original)
assert m.OLD not in updated
for host in ['http://3.211.103.160','https://3.211.103.160','n8n.mijaelflores.dev']:
 a,b=m.block(original,host);c,d=m.block(updated,host)
 assert original[a:b]==updated[c:d],host
c,d=m.block(updated,m.NEW);site=updated[c:d]
assert site.count('\n\t@telegram_bot {')==1
assert site.index('handle @telegram_bot')<site.index('handle /webhook/balto-bot-webhook/webhook')
assert 'BALTO_TELEGRAM_WEBHOOK_SECRET' in site
assert 'header_up X-Telegram-Bot-Api-Secret-Token baltoBot_MensajedeTelegram' in site
assert 'reverse_proxy drupal:80' in site
print('OK: ruta Telegram autenticada trasladada; web y editores sin cambios')
sample='''# configuración privada
WEBHOOK_URL=https://baltovet.mooo.com/
N8N_EDITOR_BASE_URL=https://3.211.103.160/
TELEGRAM_BOT_TOKEN=fixture-private
BALTO_TELEGRAM_WEBHOOK_SECRET=fixture-secret
'''
result=m.migrate_env(sample)
assert 'WEBHOOK_URL=https://balto.mijaelflores.dev/' in result
assert 'N8N_WEBHOOK_URL=https://balto.mijaelflores.dev/' in result
for line in sample.splitlines():
 if not line.startswith('WEBHOOK_URL='):assert line in result
assert m.migrate_env(result)==result
print('OK: solo cambia la dirección pública; conserva claves y editor; actualización idempotente')
try:m.migrate_caddy(updated)
except ValueError:pass
else:raise AssertionError('Debe detenerse ante una configuración distinta de la inspeccionada')
print('OK: detiene una aplicación duplicada o sobre un proxy diferente')
