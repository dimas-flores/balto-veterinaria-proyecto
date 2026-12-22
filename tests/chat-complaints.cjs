const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const read = name => fs.readFileSync(path.join(root, 'n8n/code', name), 'utf8');
const flow = JSON.parse(fs.readFileSync(path.join(root, 'n8n/workflows/chatbot.json'), 'utf8'));
const node = name => flow.nodes.find(n => n.name === name).parameters.jsCode;
const complaints = [
  'tengo una queja sobre el alimento',
  'quiero hacer un reclamo por el alimento para mi gato',
  'me vendieron alimento vencido',
  'quiero una devolución de Dog Chow',
  'necesito un cambio de alimento, vino en mal estado',
  'mi reclamo es por el alimento de 3 kilos',
  'quiero devolver el alimento para conejo',
  'quiero reclamar y cuánto cuesta el alimento',
];
for (const source of [read('detect.js'), node('¿Qué pregunta el cliente?')]) {
  const detect = new Function('$input', source);
  for (const message of complaints) for (const noAi of [true, false]) {
    const body = {message, noAi, productSku: 'BAL-001', shoppingSpecies: 'gato', shoppingCategory: 'alimentos', shoppingProduct: 'Dog Chow',
      conversation: [{role: 'user', text: 'quiero alimento'}, {role: 'assistant', text: '¿Para perro o gato?', intent: 'product'}]};
    const context = detect({first: () => ({json: {body}})})[0].json;
    assert.equal(context.intent, 'complaint', message);
    assert(!context.secondaryQuestion, message);
    const validate = new Function('$', '$input', read('gemini-validate.js'));
    const lookup = () => ({first: () => ({json: context})});
    const malicious = {candidates: [{finishReason: 'STOP', content: {parts: [{text: '{"intent":"product","q":"alimento"}'}]}}]};
    assert.equal(validate(lookup, {first: () => ({json: malicious})})[0].json.intent, 'complaint');
    const prepared = new Function('$', '$input', node('Asistente BALTO · Preparar respuesta'));
    const result = prepared(() => ({all: () => [{json: context}]}), {all: () => [{json: {contact: {}, response: {}, plan: {path: '/api/vet/schedule'}}}]})[0].json;
    assert.equal(result.body.intent, 'complaint');
    assert.equal(result.skipAi, true);
    assert.match(result.body.reply, /Lamento/);
    assert.match(result.body.reply, /número de pedido/);
    assert.match(result.body.reply, /986 866036/);
    assert.doesNotMatch(result.body.reply, /perro|gato|especie|tama[ñn]o|aprobado|reembolso/i);
    assert.equal(result.body.links[0].url, 'https://wa.me/51986866036');
  }
  for (const message of ['36', 'pedido 36', 'mi pedido 36']) {
    const context = detect({first: () => ({json: {body: {message, conversation: [{role: 'assistant', text: '¿Número de pedido?', intent: 'complaint'}]}}})})[0].json;
    assert.equal(context.intent, 'complaint', message);
  }
  const clinical = detect({first: () => ({json: {body: {message: 'reclamo por alimento vencido, mi perro no respira'}}})})[0].json;
  assert.equal(clinical.intent, 'clinical');
  assert.equal(clinical.urgent, true);
}
console.log('OK: ocho reclamos con y sin IA e historial, prioridad frente a Gemini, respuesta amable, WhatsApp, seguimiento de pedido y urgencia clínica');
