const fs = require('node:fs');
const assert = require('node:assert/strict');
const flow = JSON.parse(fs.readFileSync('n8n/workflows/chatbot.json', 'utf8'));
const node = name => flow.nodes.find(n => n.name === name).parameters.jsCode;
const detect = new Function('$input', node('¿Qué pregunta el cliente?'));
const prepare = new Function('$', '$input', node('Asistente BALTO · Preparar respuesta'));
for (const methods of [
  ['Mercado Pago de prueba (sin cobro real)', 'Yape coordinado', 'pago al recoger'],
  ['Yape coordinado', 'pago al recoger'],
]) {
  const context = detect({first: () => ({json: {body: {message: 'como puedo pagar', noAi: false}}})})[0].json;
  const result = prepare(() => ({all: () => [{json: context}]}), {all: () => [{json: {contact: {data: {payment_methods: 'Tarjeta, Yape y efectivo', web_payment_methods: methods}}, response: {}, plan: {path: '/api/vet/schedule'}}}]})[0].json;
  assert.equal(result.body.intent, 'payments');
  assert.equal(result.skipAi, true);
  assert.match(result.body.reply, /Yape coordinado/);
  assert.match(result.body.reply, /pago al recoger/);
  if (methods.some(x => x.includes('Mercado Pago'))) assert.match(result.body.reply, /Mercado Pago de prueba \(sin cobro real\)/);
  else assert.doesNotMatch(result.body.reply, /Mercado Pago/);
}
console.log('OK: el chat informa únicamente los medios web publicados y distingue las pruebas sin cobro real');
