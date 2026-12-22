#!/usr/bin/env python3
"""Transformación limitada de Caddy y .env para migrar el webhook de Telegram."""
import re
from pathlib import Path

OLD = 'baltovet.mooo.com'
NEW = 'balto.mijaelflores.dev'
BOT_PATH = '/webhook/balto-bot-webhook/webhook'

def block(text, host):
    matches = list(re.finditer(r'^' + re.escape(host) + r'\s*\{\s*$', text, re.M))
    if len(matches) != 1:
        raise ValueError('Se esperaba un único bloque de ' + host)
    start = matches[0].start()
    depth = 0
    for i in range(text.index('{', start), len(text)):
        depth += (text[i] == '{') - (text[i] == '}')
        if depth == 0:
            return start, i + 1
    raise ValueError('Bloque sin cerrar: ' + host)

def migrate_caddy(text):
    a, b = block(text, OLD)
    old = text[a:b]
    marker = '\thandle ' + BOT_PATH + ' {'
    cutoff = old.index(marker)
    telegram = old[old.index('{')+1:cutoff].strip('\n')
    if '@telegram_bot' not in telegram or 'BALTO_TELEGRAM_WEBHOOK_SECRET' not in telegram:
        raise ValueError('No se reconoció la protección de Telegram')
    without = text[:a] + text[b:]
    c, d = block(without, NEW)
    site = without[c:d]
    if '@telegram_bot' in site or site.count(marker) != 1:
        raise ValueError('La ruta del sitio cambió desde la inspección')
    site = site.replace(marker, telegram + '\n\n' + marker, 1)
    return without[:c] + site + without[d:]

def migrate_env(text):
    for key, value in [('WEBHOOK_URL', 'https://' + NEW + '/'), ('N8N_WEBHOOK_URL', 'https://' + NEW + '/')]:
        pattern = r'^(?:export\s+)?' + key + r'\s*=.*$'
        count = len(re.findall(pattern, text, re.M))
        if count > 1: raise ValueError('Variable repetida: ' + key)
        if count: text = re.sub(pattern, key + '=' + value, text, flags=re.M)
        else: text = text.rstrip('\n') + '\n' + key + '=' + value + '\n'
    # Una variable antigua del sitio de Telegram deja de apuntar al dominio retirado.
    text = re.sub(r'^(BALTO_TELEGRAM_SITE_ADDRESS=)[^\n]*$', r'\g<1>' + NEW, text, flags=re.M)
    return text

if __name__ == '__main__':
    import sys
    stage, root = map(Path, sys.argv[1:3])
    (stage/'candidate.Caddyfile').write_text(migrate_caddy((root/'deploy/Caddyfile').read_text()))
    (stage/'candidate.env').write_text(migrate_env((root/'.env').read_text()))
    (stage/'candidate.env').chmod(0o600)
