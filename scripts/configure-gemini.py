#!/usr/bin/env python3
"""Guarda la clave de Gemini mediante un prompt oculto; nunca la imprime."""
import argparse
import getpass
import os
from pathlib import Path
import re
import tempfile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--env', default='.env')
parser.add_argument('--model', default='gemini-3.5-flash-lite')
parser.add_argument('--keys', type=int, choices=(1, 2, 3), default=1,
                    help='Número de claves para la cadena de respaldo (1 a 3).')
args = parser.parse_args()
path = Path(args.env).resolve()
if not path.is_file():
    parser.error('Primero crea el archivo .env del proyecto.')
if not re.fullmatch(r'[a-z0-9.-]+', args.model):
    parser.error('Modelo inválido.')
keys = []
for number in range(1, args.keys + 1):
    key = getpass.getpass(f'Clave API de Gemini {number} (entrada oculta): ').strip()
    if len(key) < 20 or not re.fullmatch(r'[A-Za-z0-9_.-]+', key):
        parser.error(f'La clave {number} no tiene un formato válido.')
    if key in keys:
        parser.error('Las claves deben ser distintas para servir como respaldo.')
    keys.append(key)
updates = {'GEMINI_ENABLED': 'true', 'GEMINI_MODEL': args.model,
           'GEMINI_API_KEY': keys[0]}
for number in (2, 3):
    updates[f'GEMINI_API_KEY_{number}'] = keys[number - 1] if len(keys) >= number else ''
    updates[f'GEMINI_MODEL_{number}'] = args.model if len(keys) >= number else ''
lines = [line for line in path.read_text().splitlines() if line.split('=', 1)[0] not in updates]
lines += [f'{name}={value}' for name, value in updates.items()]
fd, temporary = tempfile.mkstemp(prefix='.gemini-', dir=path.parent)
try:
    with os.fdopen(fd, 'w') as stream:
        stream.write('\n'.join(lines) + '\n')
    os.replace(temporary, path)
finally:
    if os.path.exists(temporary):
        os.unlink(temporary)
print(f'{len(keys)} clave(s) guardada(s) con permisos privados. Reinicia n8n para activarlas.')
