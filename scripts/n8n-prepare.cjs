// Este proceso se ejecuta antes de n8n. Ningún secreto se añade al workflow.
const fs = require('node:fs');
const crypto = require('node:crypto');
// CHAT_ALLOWED_ORIGIN admite varios orígenes separados por coma (p. ej. IP y localhost).
const origins = [...new Set((process.env.CHAT_ALLOWED_ORIGIN || '').split(',').map(v => v.trim()).filter(Boolean).map(v => new URL(v).origin))];
if (!origins.length) throw new Error('Falta CHAT_ALLOWED_ORIGIN, por ejemplo http://IP:8080');
// Varios orígenes públicos: enlaces relativos para conservar IP y dominio HTTPS.
const base = origins.length > 1 ? '' : new URL(process.env.DRUPAL_BASE_URL).origin;
const workflow = JSON.parse(fs.readFileSync('/workflows/chatbot.json', 'utf8'));
const dataWorkflow = JSON.parse(fs.readFileSync('/workflows/chat-datos.json', 'utf8'));
const node = (name, flow = workflow) => {
  const found = flow.nodes.find(n => n.name === name);
  if (!found) throw new Error(`Falta el nodo «${name}» en ${flow.name}`);
  return found;
};
const setConst = (name, pattern, value, flow) => {
  const params = node(name, flow).parameters;
  if (!pattern.test(params.jsCode)) throw new Error(`No se pudo adaptar la URL del nodo «${name}»`);
  params.jsCode = params.jsCode.replace(pattern, value);
};
node('Recibir chat').parameters.options.allowedOrigins = origins.join(',');
setConst('¿Qué pregunta el cliente?', /const allowedOrigins = \[[^\]\n]*\];/, `const allowedOrigins = ${JSON.stringify(origins)};`);
setConst('Asistente BALTO · Preparar respuesta', /const publicBase = '[^'\n]*';/, `const publicBase = ${JSON.stringify(base)};`, dataWorkflow);
setConst('Asistente BALTO · Preparar respuesta', /const publicBase = '[^'\n]*';/, `const publicBase = ${JSON.stringify(base)};`);
const geminiKey = (process.env.GEMINI_API_KEY || '').trim();
const geminiEnabled = process.env.GEMINI_ENABLED === 'true' && !!geminiKey;
const model = process.env.GEMINI_MODEL || 'gemini-3.5-flash-lite';
if (!/^[a-z0-9.-]+$/.test(model)) throw new Error('Modelo Gemini inválido');
if (geminiEnabled) {
  node('Gemini principal').parameters.modelId.value = `models/${model}`;
} else {
  const optionalNodes = ['Gemini principal'];
  workflow.connections['Validar y dirigir'].main[1] =
    [{node: 'Revisar qué pide el cliente', type: 'main', index: 0}];
  workflow.nodes = workflow.nodes.filter(item => !optionalNodes.includes(item.name));
  for (const name of optionalNodes) delete workflow.connections[name];
}
const draftingNodes = ['¿Redactar con Gemini?', 'Redactar con Gemini', 'Validar redacción principal', 'Devolver respuesta'];
let omitDrafting = [];
if (geminiEnabled) {
  node('Redactar con Gemini', dataWorkflow).parameters.modelId.value = `models/${model}`;
  node('Redactar con Gemini').parameters.modelId.value = `models/${model}`;
} else {
  omitDrafting = draftingNodes;
  delete dataWorkflow.connections['Asistente BALTO · Preparar respuesta'];
}
dataWorkflow.nodes = dataWorkflow.nodes.filter(item => !omitDrafting.includes(item.name));
for (const name of omitDrafting) delete dataWorkflow.connections[name];
if (!geminiEnabled) {
  workflow.nodes = workflow.nodes.filter(item => !draftingNodes.includes(item.name));
  for (const name of draftingNodes) delete workflow.connections[name];
  workflow.connections['Asistente BALTO · Preparar respuesta'] = {
    main: [[{node: 'Enviar respuesta', type: 'main', index: 0}]],
  };
}

const alertChat = (process.env.TELEGRAM_CHAT_ID || '').trim();
const alertsEnabled = !!(process.env.TELEGRAM_BOT_TOKEN || '').trim() && /^-?\d+$/.test(alertChat);
if (!alertsEnabled) {
  const alertNodes = ['¿Sin respuesta?', 'Avisar pregunta sin respuesta'];
  workflow.nodes = workflow.nodes.filter(item => !alertNodes.includes(item.name));
  for (const name of ['Enviar respuesta', ...alertNodes]) delete workflow.connections[name];
}
if (alertsEnabled) workflow.settings.errorWorkflow = 'baltoErroresChat';
const errorWorkflow = fs.readFileSync('/workflows/chat-errores.json', 'utf8')
  .replaceAll('__TELEGRAM_CHAT_ID__', alertChat || '0');
fs.writeFileSync('/tmp/balto-chat-errores.json', errorWorkflow, {mode: 0o600});
fs.writeFileSync('/tmp/balto-errors-enabled', alertsEnabled ? '1' : '0', {mode: 0o600});
const serialized = JSON.stringify(workflow).replaceAll('__TELEGRAM_CHAT_ID__', alertChat || '0');
const serializedData = JSON.stringify(dataWorkflow);
fs.writeFileSync('/tmp/balto-chat-datos.json', serializedData, { mode: 0o600 });
fs.writeFileSync('/tmp/balto-chatbot.json', serialized, { mode: 0o600 });
const orderSecret = (process.env.BALTO_N8N_SECRET || '').trim();
const telegramToken = (process.env.TELEGRAM_BOT_TOKEN || '').trim();
const telegramChat = (process.env.TELEGRAM_CHAT_ID || '').trim();
if (telegramChat && !/^-?\d+$/.test(telegramChat)) throw new Error('TELEGRAM_CHAT_ID inválido');
const stockThreshold = Number.parseInt(process.env.STOCK_ALERT_THRESHOLD || '5', 10);
if (!Number.isInteger(stockThreshold) || stockThreshold < 0 || stockThreshold > 100000) throw new Error('STOCK_ALERT_THRESHOLD inválido');
const ordersEnabled = orderSecret.length >= 32 && !!telegramToken && !!telegramChat;
// El Telegram Trigger solo funciona con una URL pública HTTPS.
const botEnabled = ordersEnabled && /^https:\/\//.test(process.env.WEBHOOK_URL || '');
const fill = f => fs.readFileSync(f, 'utf8')
  .replaceAll('__TELEGRAM_CHAT_ID__', telegramChat || '0')
  .replaceAll('__STOCK_THRESHOLD__', String(stockThreshold))
  .replaceAll('__TELEGRAM_PAYMENT_BUTTON__', botEnabled ? 'enabled' : 'disabled');
const orders = fill('/workflows/pedidos.json');
const adminWorkflow = JSON.parse(fill('/workflows/admin-telegram.json'));
// Local sin HTTPS: conservar los avisos, pero no registrar el webhook de Telegram.
const telegramTrigger = adminWorkflow.nodes.find(item => item.type === 'n8n-nodes-base.telegramTrigger');
if (!telegramTrigger) throw new Error('Falta la entrada de Telegram');
telegramTrigger.disabled = !botEnabled;
if (alertsEnabled) adminWorkflow.settings.errorWorkflow = 'baltoErroresChat';
const bot = JSON.stringify(adminWorkflow);
fs.writeFileSync('/tmp/balto-pedidos.json', orders, { mode: 0o600 });
fs.writeFileSync('/tmp/balto-bot.json', bot, { mode: 0o600 });
fs.writeFileSync('/tmp/balto-orders-enabled', ordersEnabled ? '1' : '0', { mode: 0o600 });
fs.writeFileSync('/tmp/balto-bot-enabled', ordersEnabled ? '1' : '0', { mode: 0o600 });
fs.writeFileSync('/tmp/balto-workflow.sha256', crypto.createHash('sha256').update(serialized + serializedData + errorWorkflow + orders + bot + ordersEnabled + botEnabled + (process.env.WEBHOOK_URL || '')).digest('hex'));
const key = process.env.VET_API_KEY;
if (!key || key.length < 32) throw new Error('Falta configurar VET_API_KEY.');
const credentials = [{ id: 'baltoDrupalApi', name: 'BALTO API interna', type: 'httpHeaderAuth', data: { name: 'X-API-KEY', value: key } }];
credentials.push({id: 'baltoAdminApi', name: 'BALTO API administración', type: 'httpCustomAuth', data: {json: JSON.stringify({headers: {'X-API-KEY': key, 'X-Balto-Secret': ordersEnabled ? orderSecret : 'disabled'}})}});
for (const [id, name, value] of [['baltoGeminiApi', 'BALTO Gemini', geminiKey]]) {
  credentials.push({id, name, type: 'googlePalmApi', data: {host: 'https://generativelanguage.googleapis.com', apiKey: geminiEnabled ? value : 'disabled'}});
}
credentials.push({ id: 'baltoPedidoSecret', name: 'BALTO secreto de pedidos', type: 'httpHeaderAuth', data: { name: 'X-Balto-Secret', value: ordersEnabled ? orderSecret : crypto.randomBytes(32).toString('hex') } });
credentials.push({ id: 'baltoTelegram', name: 'BALTO Telegram', type: 'telegramApi', data: { accessToken: telegramToken || 'disabled', baseUrl: 'https://api.telegram.org' } });
fs.writeFileSync('/tmp/balto-credentials.json', JSON.stringify(credentials), {mode: 0o600});
