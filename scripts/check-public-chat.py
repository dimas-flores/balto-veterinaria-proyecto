#!/usr/bin/env python3
"""Comprueba la configuración pública y el chat web; no modifica AWS."""
import json
import time
import urllib.request
import urllib.error
from html.parser import HTMLParser
from urllib.parse import urlparse, urljoin

site = 'https://balto.mijaelflores.dev'
class SettingsParser(HTMLParser):
    active = False
    text = ''
    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        self.active = tag == 'script' and attrs.get('data-drupal-selector') == 'drupal-settings-json'
    def handle_endtag(self, tag):
        if tag == 'script': self.active = False
    def handle_data(self, data):
        if self.active: self.text += data

try:
    with urllib.request.urlopen(site, timeout=20) as response:
        html = response.read().decode('utf-8')
    parser = SettingsParser();parser.feed(html)
    settings = json.loads(parser.text)
    configured = settings.get('baltoChat', {}).get('webhookUrl', '')
    print('Dirección que usa el chat de la página:', configured or '(vacía)')
    parsed = urlparse(configured)
    if not parsed.scheme or not parsed.netloc: print('Ruta relativa: el JavaScript debe resolverla con el dominio de la página.')
    if parsed.scheme == 'http': print('ERROR: la página HTTPS intenta llamar a HTTP (contenido mixto).')
except Exception as exc:
    print('No se pudo leer la configuración pública:', type(exc).__name__)
    configured = ''

def check(label, url, no_ai=True):
    request = urllib.request.Request(url, data=json.dumps({'message': 'hola', 'noAi': no_ai, 'conversation': []}).encode(), headers={'Content-Type': 'application/json', 'Origin': site})
    start = time.monotonic()
    try:
        with urllib.request.urlopen(request, timeout=30) as response:
            result = json.load(response)
        reply = result.get('reply')
        print(f'{label}: respuesta en {time.monotonic()-start:.1f}s; intención={result.get("intent")}; texto válido={isinstance(reply,str) and bool(reply)}')
        if isinstance(reply,str): print('  '+reply[:170].replace('\n',' '))
    except urllib.error.HTTPError as exc: print(f'{label}: ERROR HTTP {exc.code}')
    except Exception as exc: print(f'{label}: ERROR {type(exc).__name__} tras {time.monotonic()-start:.1f}s')

canonical=site+'/webhook/chat'
check('Chat por el dominio actual, sin IA',canonical)
if configured and urljoin(site,configured) != canonical:
    check('Dirección configurada actualmente',urljoin(site,configured))
check('Chat por el dominio actual, con IA',canonical,False)
