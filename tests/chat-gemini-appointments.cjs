const fs = require('node:fs');
const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'n8n/code/gemini-validate.js'), 'utf8');
const flow = JSON.parse(fs.readFileSync(path.join(root, 'n8n/workflows/chatbot.json'), 'utf8'));
const generated = flow.nodes.find(n => n.name === 'Revisar qué pide el cliente').parameters.jsCode;
for (const code of [source, generated]) {
  const validate = new Function('$', '$input', code);
  for (const [text, local, model, expected] of [
    ['me ayudas a programar una visita para mi mascota', 'unknown', 'schedule', 'appointment'],
    ['quiero coordinar una consulta', 'unknown', 'schedule', 'appointment'],
    ['cual es el horario de visitas', 'schedule', 'schedule', 'schedule'],
    ['quiero programar una cita mi perro no respira', 'clinical', 'schedule', 'clinical'],
    ['quiero reservar dog chow', 'product', 'product', 'product'],
  ]) {
    const context = {status: 200, intent: local, text, q: ''};
    const lookup = () => ({first: () => ({json: context})});
    const input = {first: () => ({json: {candidates: [{finishReason: 'STOP', content: {parts: [{text: JSON.stringify({intent: model, q: model === 'product' ? 'dog chow' : ''})}]}}]}})};
    assert.equal(validate(lookup, input)[0].json.intent, expected, text);
  }
}
console.log('OK: Gemini distingue programar citas, horarios, productos y prioridad clínica');
