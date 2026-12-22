#!/usr/bin/env python3
"""Pruebas de lectura y chat público: no crea pedidos, reservas ni pagos."""
import json
import pathlib
import sys
import time
import urllib.error
import urllib.request
from html.parser import HTMLParser
from urllib.parse import urljoin, urlparse

SITE = 'https://balto.mijaelflores.dev'
report = []

def record(label, ok, **details):
    report.append({'check': label, 'ok': ok, **details})
    print(('OK' if ok else 'REVISAR') + ': ' + label + ' ' + json.dumps(details, ensure_ascii=False), flush=True)

class Settings(HTMLParser):
    def __init__(self):
        super().__init__()
        self.active = False
        self.parts = []
    def handle_starttag(self, tag, attrs):
        if tag == 'script':
            self.active = dict(attrs).get('data-drupal-selector') == 'drupal-settings-json'
    def handle_endtag(self, tag):
        if tag == 'script':
            self.active = False
    def handle_data(self, data):
        if self.active:
            self.parts.append(data)

for path in ['/', '/tienda', '/carrito/resumen', '/modules/custom/vet_api/img/qr-yape.png']:
    try:
        with urllib.request.urlopen(SITE + path, timeout=25) as response:
            content = response.read()
            record('Web ' + path, response.status == 200, status=response.status)
        if path == '/':
            parser = Settings()
            parser.feed(content.decode('utf-8'))
            settings = json.loads(''.join(parser.parts))
            webhook = settings.get('baltoChat', {}).get('webhookUrl', '')
            record('Dirección del chat', bool(webhook) and urljoin(SITE, webhook) == SITE+'/webhook/chat', direccion=webhook)
    except Exception as exc:
        record('Web ' + path, False, error=type(exc).__name__)

cases = [
    ('Saludo sin IA', 'hola', True, {'greeting'}),
    ('Horario sin IA', 'qué horarios tienen', True, {'schedule'}),
    ('Catálogo sin IA', 'muéstrame el catálogo', True, {'catalog'}),
    ('Producto sin IA', 'cuánto cuesta Dog Chow', True, {'product'}),
    ('Servicios sin IA', 'qué servicios tienen', True, {'services'}),
    ('Medios de pago sin IA', 'cómo puedo pagar', True, {'payments'}),
    ('Reserva sin IA', 'quiero reservar', True, {'appointment'}),
    ('Producto inexistente', 'tienen producto-inexistente-fixture', True, {'product'}),
    ('Solicitud ambigua', 'quiero ayuda', True, {'unknown'}),
    ('Prioridad clínica', 'mi perro no respira', True, {'clinical'}),
    ('Horario con IA permitida', 'qué horarios tienen', False, {'schedule'}),
    ('Reserva con IA permitida', 'me ayudas a programar una visita para mi mascota', False, {'appointment'}),
    ('Interpretación con Gemini', 'me das una mano para pactar una atencion veterinaria para mi mascota', False, {'appointment'}),
]
for label, message, no_ai, intents in cases:
    started = time.monotonic()
    try:
        payload = json.dumps({'message': message, 'noAi': no_ai, 'conversation': []}).encode()
        request = urllib.request.Request(SITE+'/webhook/chat', data=payload,
            headers={'Content-Type': 'application/json', 'Origin': SITE})
        with urllib.request.urlopen(request, timeout=65) as response:
            result = json.load(response)
        reply = result.get('reply')
        ok = isinstance(reply, str) and bool(reply.strip()) and result.get('intent') in intents
        if label == 'Interpretación con Gemini':
            ok = ok and result.get('engine') == 'gemini'
        links = result.get('links', [])
        for link in links if isinstance(links, list) else []:
            if isinstance(link, dict) and link.get('url'):
                host = (urlparse(link['url']).hostname or '').lower()
                if host.endswith('.mooo.com') or host == 'localhost' or host == 'drupal':
                    ok = False
        record(label, ok, intent=result.get('intent'), motor=result.get('engine'),
            segundos=round(time.monotonic()-started, 1), respuesta=(reply or '')[:240])
    except Exception as exc:
        record(label, False, error=type(exc).__name__)

destination = pathlib.Path(sys.argv[1]) if len(sys.argv)>1 else pathlib.Path.home()/'.local/share/balto-dev/public-review.json'
destination.parent.mkdir(parents=True, exist_ok=True)
destination.write_text(json.dumps(report, ensure_ascii=False, indent=2))
print('Informe guardado:', destination, flush=True)
print('La prueba con IA permitida no demuestra que Gemini se utilizó; la de interpretación exige motor=gemini.', flush=True)
print('No se probaron cobros, aprobaciones manuales, creación de citas ni entregas de Telegram.', flush=True)
sys.exit(1 if any(not item['ok'] for item in report) else 0)
