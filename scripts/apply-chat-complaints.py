#!/usr/bin/env python3
"""Parche de nodos revisados, sin cambiar orígenes, credenciales ni conexiones."""
import json
import pathlib
import re
import shutil
import sys
import tempfile

def normalize(text):
    text = re.sub(r'^const allowedOrigins = .*?;', 'const allowedOrigins = ["ORIGIN"];', text, flags=re.M)
    return re.sub(r'^const publicBase = .*?;', 'const publicBase = "BASE";', text, flags=re.M)

def apply(root, payload):
    path = root/'n8n/workflows/chatbot.json'
    flow = json.loads(path.read_text())
    nodes = {node['name']: node for node in flow['nodes']}
    changes = []
    for entry in payload:
        target = nodes[entry['node']]['parameters']
        for key in entry['keys'][:-1]:
            target = target[key]
        key = entry['keys'][-1]
        current = target[key]
        if normalize(current) not in [normalize(entry['before']), normalize(entry['after'])]:
            raise SystemExit('El nodo '+entry['node']+' tiene cambios distintos. No se modificó el flujo.')
        replacement = entry['after']
        for pattern in [r'^const allowedOrigins = .*?;', r'^const publicBase = .*?;']:
            existing = re.search(pattern, current, flags=re.M)
            if existing:
                replacement = re.sub(pattern, lambda _: existing.group(), replacement, flags=re.M)
        changes.append((target, key, replacement))
    backup_root = root/'backups'
    backup_root.mkdir(exist_ok=True)
    backup = pathlib.Path(tempfile.mkdtemp(prefix='chat-complaints-', dir=backup_root))
    shutil.copy2(path, backup/'chatbot.json')
    for target, key, replacement in changes:
        target[key] = replacement
    path.write_text(json.dumps(flow, ensure_ascii=False, indent=2)+'\n')
    print('Respaldo:', backup.resolve())

if __name__ == '__main__':
    apply(pathlib.Path.cwd(), json.loads(pathlib.Path(sys.argv[1]).read_text()))
