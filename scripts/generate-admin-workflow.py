#!/usr/bin/env python3
"""Reúne Telegram y avisos; conserva los IDs públicos y cada rama original."""
import copy
import json
from pathlib import Path
root = Path(__file__).resolve().parents[1]
folder = root / 'n8n/workflows'
bot = json.loads((folder / 'bot.json').read_text())
orders = json.loads((folder / 'pedidos.json').read_text())
assert not ({n['name'] for n in bot['nodes']} & {n['name'] for n in orders['nodes']})
assert not ({n['id'] for n in bot['nodes']} & {n['id'] for n in orders['nodes']})
merged = copy.deepcopy(bot)
merged['name'] = 'BALTO · Administración por Telegram'
merged['active'] = False
merged['nodes'] += copy.deepcopy(orders['nodes'])
merged['connections'].update(copy.deepcopy(orders['connections']))
# Un solo envío con teclado opcional, sin duplicar la rama de pedido.
by_name = {n['name']: n for n in merged['nodes']}
sender = by_name['Avisar por Telegram']['parameters']
sender['replyMarkup'] = '={{ $json.canConfirm === true ? "inlineKeyboard" : "none" }}'
sender['inlineKeyboard'] = copy.deepcopy(by_name['Avisar con botón de pago']['parameters']['inlineKeyboard'])
removed = {'¿Pago coordinado?', 'Avisar con botón de pago', '¿Confirmación de pago?', '¿Aviso revisado?'}
merged['nodes'] = [n for n in merged['nodes'] if n['name'] not in removed]
for name in removed: merged['connections'].pop(name, None)
def route(*names):
    return {'main': [[{'node': name, 'type': 'main', 'index': 0}] for name in names]}
merged['connections']['Armar mensaje'] = route('Avisar por Telegram')
# Conservar la validación exacta de callbacks y la autorización del chat.
confirmation = by_name['¿Confirmación de pago?']['parameters']['conditions']['conditions'][0]['leftValue'][3:-2].strip()
reviewed = by_name['¿Aviso revisado?']['parameters']['conditions']['conditions'][0]['leftValue'][3:-2].strip()
merged['nodes'].append({
    'id': 'Elegir acción del dueño', 'name': 'Elegir acción del dueño',
    'type': 'n8n-nodes-base.switch', 'typeVersion': 3.2,
    'parameters': {'mode': 'expression', 'numberOutputs': 3,
                   'output': '={{ (' + confirmation + ') ? 0 : ((' + reviewed + ') ? 1 : 2) }}'},
})
merged['connections']['Solo mi chat'] = {'main': [route('Elegir acción del dueño')['main'][0], []]}
merged['connections']['Elegir acción del dueño'] = route('Registrar pago en Drupal', 'Responder revisada', 'Interpretar')
# Autorizar y leer el comando en un solo paso. Los callbacks conservan el evento.
auth_expression = by_name['Solo mi chat']['parameters']['conditions']['conditions'][0]['leftValue'][3:-2].strip().replace('$json', 'event')
parser = by_name['Interpretar']['parameters']['jsCode']
by_name['Interpretar']['parameters']['jsCode'] = (
    "const event = $input.first().json;\nconst allowedChat = '__TELEGRAM_CHAT_ID__';\n"
    + 'if ((' + auth_expression + ') !== allowedChat) return [];\n'
    + 'const parsed = (() => {\n' + parser + '\n})();\n'
    + 'return [{json: {...event, ...parsed[0].json}}];'
)
merged['connections']['Mensaje de Telegram'] = route('Interpretar')
merged['connections']['Interpretar'] = route('Elegir acción del dueño')
for name in ['Solo mi chat', 'Elegir comando', 'Leer stock', 'Leer pedidos']:
    merged['nodes'] = [n for n in merged['nodes'] if n['name'] != name]
    merged['connections'].pop(name, None)
action = next(n for n in merged['nodes'] if n['name'] == 'Elegir acción del dueño')
action['parameters']['numberOutputs'] = 4
action['parameters']['output'] = '={{ (' + confirmation + ') ? 0 : ((' + reviewed + ') ? 1 : (["stock", "pedidos"].includes($json.cmd) ? 2 : 3)) }}'
merged['connections']['Elegir acción del dueño'] = route('Registrar pago en Drupal', 'Responder revisada', 'Consultar tienda', 'Formatear respuesta')
reader = copy.deepcopy(by_name['Leer stock'])
reader.update(id='Consultar tienda', name='Consultar tienda')
reader['parameters']['genericAuthType'] = 'httpCustomAuth'
reader['credentials'] = {'httpCustomAuth': {'id': 'baltoAdminApi', 'name': 'BALTO API administración'}}
reader['parameters']['url'] = '={{ $("Interpretar").first().json.cmd === "pedidos" ? "http://drupal/api/balto/pedidos" : "http://drupal/api/vet/products" }}'
reader['parameters']['options']['pagination']['pagination']['completeExpression'] = '={{ $("Interpretar").first().json.cmd !== "stock" || !Array.isArray($response.body.data) || $response.body.data.length < 50 }}'
merged['nodes'].append(reader)
merged['connections']['Consultar tienda'] = route('Formatear respuesta')
# Compartir el formato y el envío sin alterar los tres disparadores.
message_code = (
    "if ($('Recibir pedido').isExecuted) {\n" + by_name['Armar mensaje']['parameters']['jsCode']
    + "\n} else if ($('Interpretar').isExecuted) {\n" + by_name['Formatear respuesta']['parameters']['jsCode']
    + "\n} else {\n" + by_name['Filtrar stock bajo']['parameters']['jsCode'] + '\n}'
)
merged['nodes'].append({'id': 'Preparar mensaje', 'name': 'Preparar mensaje', 'type': 'n8n-nodes-base.code', 'typeVersion': 2, 'parameters': {'jsCode': message_code}})
for name in ['Armar mensaje', 'Filtrar stock bajo', 'Formatear respuesta', 'Avisar stock bajo', 'Responder', 'Responder revisada']:
    merged['nodes'] = [n for n in merged['nodes'] if n['name'] != name]
    merged['connections'].pop(name, None)
merged['connections']['Recibir pedido'] = route('Preparar mensaje')
merged['connections']['Leer productos'] = route('Preparar mensaje')
merged['connections']['Consultar tienda'] = route('Preparar mensaje')
merged['connections']['Preparar mensaje'] = route('Avisar por Telegram')
merged['connections']['Elegir acción del dueño'] = route('Registrar pago en Drupal', 'Responder al botón', 'Consultar tienda', 'Preparar mensaje')
# Ambas clases de callback se responden con una única operación de Telegram.
callback = next(n for n in merged['nodes'] if n['name'] == 'Responder al botón')
old_text = callback['parameters']['additionalFields']['text'][3:-2].strip()
callback['parameters']['additionalFields']['text'] = '={{ (' + reviewed.replace('$json', "$('Mensaje de Telegram').first().json") + ') ? "Marcada como revisada." : (' + old_text + ') }}'
followup = next(n for n in merged['nodes'] if n['name'] == '¿Guardado en Drupal?')
confirmed = followup['parameters']['conditions']['conditions'][0]['leftValue'][3:-2].strip()
followup.update(type='n8n-nodes-base.switch', typeVersion=3.2)
followup['parameters'] = {'mode': 'expression', 'numberOutputs': 3,
    'output': '={{ (' + reviewed.replace('$json', "$('Mensaje de Telegram').first().json") + ') ? 1 : ((' + confirmed + ') ? 0 : 2) }}'}
merged['connections']['¿Guardado en Drupal?'] = {'main': [route('Actualizar aviso de pedido')['main'][0], route('Marcar como revisada')['main'][0], []]}
# Un punto de envío; pagos permanecen en su rama de confirmación autenticada.
layout = {
 'Recibir pedido': [0,0], 'Cada día': [0,280], 'Leer productos': [240,280],
 'Mensaje de Telegram': [0,650], 'Interpretar': [240,650], 'Elegir acción del dueño': [480,650],
 'Registrar pago en Drupal': [720,470], 'Responder al botón': [960,470], '¿Guardado en Drupal?': [1200,470],
 'Actualizar aviso de pedido': [1440,370], 'Marcar como revisada': [1440,600],
 'Consultar tienda': [720,850], 'Preparar mensaje': [960,100], 'Avisar por Telegram': [1200,100],
}
for node in merged['nodes']:
    node['position'] = layout[node['name']]
(folder / 'admin-telegram.json').write_text(json.dumps(merged, ensure_ascii=False, indent=2) + '\n')
print(f"Administración unificada: {len(merged['nodes'])} nodos, tres entradas, ID {merged['id']}")
