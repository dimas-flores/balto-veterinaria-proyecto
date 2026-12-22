const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'n8n/code/detect.js'), 'utf8');
const flow = JSON.parse(fs.readFileSync(path.join(root, 'n8n/workflows/chatbot.json'), 'utf8'));
const generated = flow.nodes.find(node => node.name === '¿Qué pregunta el cliente?').parameters.jsCode;
const cases = [
  ['quiero reservar', 'appointment'],
  ['me ayudas a programar una visita para mi mascota', 'appointment'],
  ['quiero coordinar una consulta', 'appointment'],
  ['quiero organizar un turno', 'appointment'],
  ['cual es el horario de visitas', 'schedule'],
  ['reservas?', 'appointment'],
  ['¿Puedo hacer una reserva?', 'appointment'],
  ['quiero reservar una cita', 'appointment'],
  ['cómo puedo agendar una consulta', 'appointment'],
  ['quiero ayuda', 'unknown'],
  ['quiero preguntar algo', 'unknown'],
  ['quiero reservar Dog Chow', 'product'],
  ['quiero un collar', 'product'],
  ['tienen Dog Chow', 'product'],
  ['quiero reservar pero mi perro no respira', 'clinical'],
];
for (const code of [source, generated]) {
  const detect = new Function('$input', code);
  for (const [message, expected] of cases) {
    for (const history of [false, true]) {
      const body = {message, noAi: true, ...(history ? {
        productSku: 'BAL-001',
        conversation: [{role: 'assistant', text: 'Este producto cuesta S/ 3.', intent: 'product'}],
      } : {})};
      const result = detect({first: () => ({json: {body}})})[0].json;
      assert.equal(result.intent, expected, `${message}, historial=${history}`);
    }
  }
}
console.log('OK: reservas, aclaraciones, productos y urgencias, con y sin historial, en fuente y flujo generado');
