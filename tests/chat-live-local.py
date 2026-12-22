#!/usr/bin/env python3
"""Consulta el chat local. No crea pedidos ni envía comandos a Telegram."""
import json
import sys
import urllib.request
import urllib.error

base = 'http://localhost:5678'
origin = 'http://localhost:8080'
cases = [
    ('Saludo', 'hola', True, {'greeting'}),
    ('Horario', '¿Qué horarios tienen?', True, {'schedule'}),
    ('Productos', '¿Cuánto cuesta Dog Chow?', True, {'product', 'catalog'}),
    ('Consulta sobre mascota', 'mi perro esta mal', True, {'clinical'}),
    ('Con IA habilitada en la petición', '¿Qué horarios tienen?', False, {'schedule'}),
]
failures = 0
for label, message, no_ai, intents in cases:
    payload = json.dumps({'message': message, 'noAi': no_ai, 'conversation': []}).encode()
    request = urllib.request.Request(base + '/webhook/chat', data=payload, headers={'Content-Type': 'application/json', 'Origin': origin})
    try:
        with urllib.request.urlopen(request, timeout=65) as response:
            body = json.load(response)
        if not isinstance(body.get('reply'), str) or not body['reply'].strip():
            raise ValueError('Respuesta vacía')
        if body.get('intent') not in intents:
            raise ValueError('Intención inesperada: ' + str(body.get('intent')))
        print(f"OK: {label} | intención={body.get('intent')} | motor={body.get('engine')}")
        print('   ' + body['reply'][:280].replace('\n', ' '))
    except (OSError, ValueError, urllib.error.URLError) as exc:
        print(f'FALLO: {label}: {exc}')
        failures += 1
        if isinstance(exc, urllib.error.URLError) and not isinstance(exc, urllib.error.HTTPError):
            break
print('Estas pruebas verifican respuestas e intenciones; contrasta el precio mostrado con la tienda.')
sys.exit(1 if failures else 0)
