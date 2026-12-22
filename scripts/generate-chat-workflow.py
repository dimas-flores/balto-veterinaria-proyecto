#!/usr/bin/env python3
"""Genera el export importable; los secretos se asignan como credencial al arrancar."""
import json
import os
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
# IP pública de la demo en EC2. Al arrancar, n8n-prepare.cjs la cambia por la del .env.
ORIGIN = os.environ.get('BALTO_PUBLIC_ORIGIN', 'http://3.211.103.160').rstrip('/')
def code(name):
    return (ROOT/'n8n/code'/name).read_text().replace('__BALTO_ORIGIN__', ORIGIN)
nodes = []
def node(name, kind, parameters, version=1, **extra):
    nodes.append(dict(id=name, name=name, type=kind if kind.startswith('@') else 'n8n-nodes-base.'+kind, typeVersion=version, position=[len(nodes)*260, 300], parameters=parameters, **extra))
node('Recibir chat', 'webhook', {'httpMethod': 'POST', 'path': 'chat', 'responseMode': 'responseNode', 'options': {'allowedOrigins': ORIGIN}}, 2.1, webhookId='balto-chat-webhook')
node('¿Qué pregunta el cliente?', 'code', {'jsCode': code('detect.js')}, 2)
# Gemini interpreta la pregunta; Drupal conserva la autoridad sobre los datos.
def gemini(name, credential, label, *, content=None, prompt='gemini-prompt.txt', max_tokens=512, on_error='continueRegularOutput', **execution_options):
    # Nodo nativo de Gemini: n8n muestra su logo. Devuelve la respuesta cruda (simplify False).
    if content is None:
        content = """={{ JSON.stringify({
            pregunta: $("¿Qué pregunta el cliente?").first().json.message,
            conversacion: $("¿Qué pregunta el cliente?").first().json.conversation ?? [],
        }) }}"""
    node(name, '@n8n/n8n-nodes-langchain.googleGemini', {
        'resource': 'text', 'operation': 'message',
        'modelId': {'__rl': True, 'mode': 'list', 'value': 'models/gemini-3.5-flash-lite'},
        'messages': {'values': [{'role': 'user', 'content': content}]},
        'simplify': False, 'jsonOutput': True,
        'options': {
            'systemMessage': (ROOT/'n8n/code'/prompt).read_text().strip(),
            'temperature': 0, 'maxOutputTokens': max_tokens,
        },
    }, 1.2, credentials={'googlePalmApi': {'id': credential, 'name': label}}, onError=on_error, **execution_options)
# Una sola IA; ante error se conservan las reglas locales.
gemini('Gemini principal', 'baltoGeminiApi', 'BALTO Gemini')
node('Revisar qué pide el cliente', 'code', {'jsCode': code('gemini-validate.js')}, 2)
def http(name, url, *, timeout=8000):
    node(name, 'httpRequest', {'url': url, 'authentication': 'genericCredentialType', 'genericAuthType': 'httpHeaderAuth', 'options': {'timeout': timeout, 'response': {'response': {'responseFormat': 'json'}}}}, 4.2, credentials={'httpHeaderAuth': {'id': 'baltoDrupalApi', 'name': 'BALTO API interna'}}, onError='continueRegularOutput')
def condition(name, expression):
    node(name, 'if', {'conditions': {
        'options': {'typeValidation': 'strict', 'version': 2},
        'conditions': [{'id': name, 'leftValue': expression,
                        'operator': {'type': 'boolean', 'operation': 'true', 'singleValue': True}}],
        'combinator': 'and',
    }, 'options': {}}, 2.2)

node('Validar y dirigir', 'switch', {
    'mode': 'expression', 'numberOutputs': 3,
    'output': '={{ $json.status !== 200 ? 0 : ($json.noAi !== true && $json.intent === "unknown" ? 1 : 2) }}',
}, 3.2)
node('Consultar Drupal', 'executeWorkflow', {
    'source': 'database',
    'workflowId': {'__rl': True, 'mode': 'id', 'value': 'baltoDatosChat'},
    'mode': 'each',
    'options': {'waitForSubWorkflow': True},
}, 1.1)
response_parameters = {'respondWith': 'json', 'responseBody': '={{ $json.body ?? {reply: $json.status === 403 ? "Este chat solo está habilitado desde la página de BALTO." : "Escribe un mensaje de entre 1 y 500 caracteres.", intent: "unknown", engine: "rules", links: []} }}', 'options': {'responseCode': '={{ $json.status }}', 'responseHeaders': {'entries': [{'name': 'Cache-Control', 'value': 'no-store'}, {'name': 'X-Content-Type-Options', 'value': 'nosniff'}]}}}
node('Combinar respuestas', 'code', {'jsCode': code('combine.js')}, 2)
node('Enviar respuesta', 'respondToWebhook', response_parameters, 1.4)
def routes(*targets):
    return {'main': [[{'node': target, 'type': 'main', 'index': 0}] for target in targets]}

main_path = [
    'Recibir chat', '¿Qué pregunta el cliente?', 'Validar y dirigir', 'Revisar qué pide el cliente',
    'Consultar Drupal', 'Combinar respuestas',
    'Enviar respuesta',
]
connections = {source: routes(target) for source, target in zip(main_path, main_path[1:])}
connections.update({
    'Validar y dirigir': routes('Enviar respuesta', 'Gemini principal', 'Revisar qué pide el cliente'),
    'Gemini principal': routes('Revisar qué pide el cliente'),
})
positions = {name: [index * 220, 300] for index, name in enumerate(main_path)}
positions['Gemini principal'] = [660, 70]

for item in nodes:
    item['position'] = positions[item['name']]

workflow = {'id': 'baltoChatbot', 'name': 'BALTO · Chatbot web', 'active': False, 'nodes': nodes, 'connections': connections, 'settings': {'executionOrder': 'v1', 'saveDataSuccessExecution': 'none', 'saveDataErrorExecution': 'none', 'saveManualExecutions': False, 'executionTimeout': 55}, 'tags': []}
(ROOT/'n8n/workflows/chatbot.json').write_text(json.dumps(workflow, ensure_ascii=False, indent=2)+'\n')


nodes = []
node('Recibir consulta', 'executeWorkflowTrigger', {'inputSource': 'passthrough'}, 1.1)
http('Ver horarios y contacto', 'http://drupal/api/vet/schedule')
condition('¿Pidió un tipo de producto?', '={{ $("Recibir consulta").first().json.intent === "category" }}')
http('Consultar categorías', 'http://drupal/api/vet/categories')
node('Elegir qué buscar', 'code', {'jsCode': code('plan.js')}, 2)
condition('¿Faltan datos?', '={{ $json.path !== "/api/vet/schedule" && !$json.reuseProduct }}')
http('Consultar productos, precios y stock', "={{ 'http://drupal' + $json.path }}")
node('Asistente BALTO · Preparar respuesta', 'code', {'jsCode': code('format.js')}, 2)

condition('¿Redactar con Gemini?', '={{ $json.status === 200 && $("Recibir consulta").first().json.noAi !== true && $("Recibir consulta").first().json.urgent !== true && $("Recibir consulta").first().json.medicationConcern !== true && !["off_topic", "assistant_privacy", "acknowledgment", "delivery", "category", "catalog"].includes($json.body.intent) }}')
draft_message = """={{ (() => {
    const prepared = $('Asistente BALTO · Preparar respuesta').first().json;
    const base = prepared.body;
    return JSON.stringify({
        pregunta: $('Recibir consulta').first().json.message,
        conversacion: $('Recibir consulta').first().json.conversation ?? [],
        intencion: base.intent,
        modo: ['identity', 'greeting', 'unknown', 'pet_care', 'clinical'].includes(base.intent) ? 'conversacion' : 'datos',
        respuestaBase: prepared.facts || base.reply,
    });
})() }}"""
gemini('Redactar con Gemini', 'baltoGeminiApi', 'BALTO Gemini',
       content=draft_message, prompt='gemini-redact.txt')
# Gemini redacta como una persona con los datos de Drupal; si falla o inventa cifras se devuelve el texto de Drupal.
node('Validar redacción principal', 'code', {'jsCode': 'const checked = (() => {\n' + code('gemini-redact.js') + '\n})();\nreturn checked.map(item => ({json: item.json.resultado ?? item.json}));'}, 2)

data_path = [
    'Recibir consulta', 'Ver horarios y contacto', '¿Pidió un tipo de producto?',
    'Elegir qué buscar', '¿Faltan datos?', 'Asistente BALTO · Preparar respuesta',
]
connections = {source: routes(target) for source, target in zip(data_path, data_path[1:])}
connections.update({
    '¿Pidió un tipo de producto?': routes('Consultar categorías', 'Elegir qué buscar'),
    'Consultar categorías': routes('Elegir qué buscar'),
    '¿Faltan datos?': routes('Consultar productos, precios y stock', 'Asistente BALTO · Preparar respuesta'),
    'Consultar productos, precios y stock': routes('Asistente BALTO · Preparar respuesta'),
    'Asistente BALTO · Preparar respuesta': routes('¿Redactar con Gemini?'),
    '¿Redactar con Gemini?': {'main': [[{'node': 'Redactar con Gemini', 'type': 'main', 'index': 0}], []]},
    'Redactar con Gemini': routes('Validar redacción principal'),
})
positions = {name: [index * 220, 300] for index, name in enumerate(data_path)}
positions.update({'Consultar categorías': [550, 100], 'Consultar productos, precios y stock': [990, 100],
                  '¿Redactar con Gemini?': [1320, 300], 'Redactar con Gemini': [1510, 100],
                  'Validar redacción principal': [1730, 100],
})
for item in nodes:
    item['position'] = positions[item['name']]

data_workflow = {
    **workflow, 'id': 'baltoDatosChat', 'name': 'BALTO · Consultar Drupal y responder',
    'nodes': nodes, 'connections': connections,
    'settings': {**workflow['settings'], 'callerPolicy': 'workflowsFromSameOwner'},
}
(ROOT/'n8n/workflows/chat-datos.json').write_text(json.dumps(data_workflow, ensure_ascii=False, indent=2)+'\n')

# Chat compacto: Drupal reúne las lecturas; n8n coordina y valida.
import copy
unified = copy.deepcopy(workflow)
keep = {'Recibir chat', '¿Qué pregunta el cliente?', 'Validar y dirigir', 'Gemini principal', 'Revisar qué pide el cliente', 'Enviar respuesta'}
unified['nodes'] = [item for item in unified['nodes'] if item['name'] in keep]
request_node = copy.deepcopy(next(item for item in data_workflow['nodes'] if item['name'] == 'Ver horarios y contacto'))
request_node.update(id='Consultar datos de Drupal', name='Consultar datos de Drupal')
request_node['parameters']['url'] = "={{ 'http://drupal/api/vet/chat-data?' + Object.entries({intent: $json.intent, q: $json.q || '', species: $json.species || '', age: $json.age || '', size: $json.size || '', group: $json.productGroup || '', category_text: $json.shoppingCategory || $json.text || ''}).map(([k,v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&') }}"
unified['nodes'].append(request_node)
prepared = copy.deepcopy(next(item for item in data_workflow['nodes'] if item['name'] == 'Asistente BALTO · Preparar respuesta'))
prepared['parameters']['jsCode'] = code('prepare-compact.js').replace('__FORMAT_CODE__', code('format.js')).replace('__COMBINE_CODE__', code('combine.js'))
unified['nodes'].append(prepared)
for name in ['¿Redactar con Gemini?', 'Redactar con Gemini', 'Validar redacción principal']:
    item = copy.deepcopy(next(item for item in data_workflow['nodes'] if item['name'] == name))
    if name == '¿Redactar con Gemini?':
        item['parameters']['conditions']['conditions'][0]['leftValue'] = '={{ $json.skipAi !== true }}'
    elif name == 'Redactar con Gemini':
        item['parameters']['messages']['values'][0]['content'] = draft_message.replace("$('Recibir consulta').first().json", "$('Asistente BALTO · Preparar respuesta').first().json.context")
    else:
        item['parameters']['jsCode'] = item['parameters']['jsCode'].replace("$('Recibir consulta').first().json", "base.context")
    unified['nodes'].append(item)
unified['connections'] = {
    'Recibir chat': routes('¿Qué pregunta el cliente?'),
    '¿Qué pregunta el cliente?': routes('Validar y dirigir'),
    'Validar y dirigir': routes('Enviar respuesta', 'Gemini principal', 'Revisar qué pide el cliente'),
    'Gemini principal': routes('Revisar qué pide el cliente'),
    'Revisar qué pide el cliente': routes('Consultar datos de Drupal'),
    'Consultar datos de Drupal': routes('Asistente BALTO · Preparar respuesta'),
    'Asistente BALTO · Preparar respuesta': routes('¿Redactar con Gemini?'),
    '¿Redactar con Gemini?': routes('Redactar con Gemini', 'Enviar respuesta'),
    'Redactar con Gemini': routes('Validar redacción principal'),
    'Validar redacción principal': routes('Enviar respuesta'),
}
spine = ['Recibir chat', '¿Qué pregunta el cliente?', 'Validar y dirigir', 'Revisar qué pide el cliente', 'Consultar datos de Drupal', 'Asistente BALTO · Preparar respuesta', '¿Redactar con Gemini?', 'Enviar respuesta']
layout = {name: [index * 210, 300] for index, name in enumerate(spine)}
layout.update({'Gemini principal': [525, 70], 'Redactar con Gemini': [1260, 70], 'Validar redacción principal': [1470, 70]})
for item in unified['nodes']:
    item['position'] = layout[item['name']]
unified['settings']['executionTimeout'] = 90
(ROOT/'n8n/workflows/chatbot.json').write_text(json.dumps(unified, ensure_ascii=False, indent=2)+'\n')



nodes = []
node('Recibir fallo de n8n', 'errorTrigger', {})
node('Avisar fallo por Telegram', 'telegram', {
    'resource': 'message', 'operation': 'sendMessage', 'chatId': '__TELEGRAM_CHAT_ID__',
    'text': '={{ (() => {\n' + code('workflow-error.js') + '\n})()[0].json.text }}', 'additionalFields': {'appendAttribution': False},
}, 1.2, credentials={'telegramApi': {'id': 'baltoTelegram', 'name': 'BALTO Telegram'}})
for index, item in enumerate(nodes):
    item['position'] = [index * 245, 250]
error_workflow = {
    **workflow, 'id': 'baltoErroresChat', 'name': 'BALTO · Avisos de errores del chatbot',
    'nodes': nodes, 'connections': {
        'Recibir fallo de n8n': routes('Avisar fallo por Telegram'),
    },
}
(ROOT/'n8n/workflows/chat-errores.json').write_text(json.dumps(error_workflow, ensure_ascii=False, indent=2)+'\n')
