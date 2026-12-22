// Comprueba el arranque sin red, secretos reales ni escrituras en /tmp.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
for (const ai of [false, true]) for (const telegram of [false, true]) {
  const writes = {};
  const env = {
    CHAT_ALLOWED_ORIGIN: telegram ? 'http://3.211.103.160,https://balto.mijaelflores.dev' : 'http://localhost:8080', DRUPAL_BASE_URL: 'http://localhost:8080',
    VET_API_KEY: 'fixture'.repeat(8), GEMINI_ENABLED: String(ai), GEMINI_API_KEY: ai ? 'fixture' : '',
    TELEGRAM_CHAT_ID: telegram ? '123' : '', TELEGRAM_BOT_TOKEN: telegram ? 'fixture' : '',
  };
  vm.runInNewContext(fs.readFileSync(path.join(root, 'scripts/n8n-prepare.cjs'), 'utf8'), {
    process: {env}, URL, Buffer,
    require: name => name === 'node:fs' ? {
      readFileSync: p => fs.readFileSync(path.join(root, 'n8n', p.replace(/^\//, '')), 'utf8'),
      writeFileSync: (p, data) => { writes[p] = data; },
    } : require(name),
  });
  for (const file of ['chatbot', 'chat-datos']) {
    const flow = JSON.parse(writes[`/tmp/balto-${file}.json`]);
    const names = new Set(flow.nodes.map(n => n.name));
    if (telegram) assert(flow.nodes.find(n=>n.name==='Asistente BALTO · Preparar respuesta').parameters.jsCode.includes('const publicBase = "";'), 'Conservar enlaces relativos para IP y dominio');
    for (const [source, output] of Object.entries(flow.connections)) {
      assert(names.has(source), source);
      for (const branch of output.main) for (const edge of branch) assert(names.has(edge.node), edge.node);
    }
    assert(names.has(file === 'chatbot' ? 'Enviar respuesta' : 'Asistente BALTO · Preparar respuesta'));
  }
  console.log(`OK: arranque y conexiones IA=${ai}, Telegram=${telegram}`);
}
// El nodo que absorbió el reenvío debe entregar exactamente el mismo resultado.
const dataFlow = JSON.parse(fs.readFileSync(path.join(root, 'n8n/workflows/chat-datos.json'), 'utf8'));
const original = new Function('$', '$input', fs.readFileSync(path.join(root, 'n8n/code/gemini-redact.js'), 'utf8'));
const compact = new Function('$', '$input', dataFlow.nodes.find(n => n.name === 'Validar redacción principal').parameters.jsCode);
const base = {status: 200, body: {intent: 'product', reply: 'Cuesta S/ 3.00', links: []}};
const lookup = name => ({first: () => ({json: name === 'Recibir consulta' ? {text: 'precio', message: 'precio'} : base})});
for (const raw of [{error: 'fixture'}, {}, {candidates: [{finishReason: 'STOP', content: {parts: [{text: '{"tipo":"respuesta","texto":"Cuesta S/ 3.00"}'}]}}]}]) {
  const input = {first: () => ({json: raw})};
  assert.deepEqual(compact(lookup, input), original(lookup, input).map(item => ({json: item.json.resultado ?? item.json})));
}
console.log('OK: redacción compacta conserva el resultado con respuesta, error y datos incompletos');
for (const file of ['chatbot', 'chat-datos']) {
  const flow = JSON.parse(fs.readFileSync(path.join(root, `n8n/workflows/${file}.json`), 'utf8'));
  for (const n of flow.nodes.filter(n => n.type === 'n8n-nodes-base.code')) new Function('$', '$input', n.parameters.jsCode);
  console.log(`${file}: ${flow.nodes.length} nodos, código JavaScript válido`);
}
const unified = JSON.parse(fs.readFileSync(path.join(root, 'n8n/workflows/chatbot.json'), 'utf8'));
assert.equal(unified.nodes.length, 11);
assert(!unified.nodes.some(n => /executeWorkflow|splitInBatches|stickyNote/.test(n.type)));
const byName = name => unified.nodes.find(n => n.name === name);
const originalFormat = new Function('$', '$input', fs.readFileSync(path.join(root, 'n8n/code/format.js'), 'utf8').replace('__BALTO_ORIGIN__','http://3.211.103.160'));
const prepared = new Function('$', '$input', byName('Asistente BALTO · Preparar respuesta').parameters.jsCode);
const schedule = {data: {whatsapp: '999999999', consultation_schedule: 'Lunes a sábado', addresses: [], hospitalization: '24 horas'}};
const contexts = [];
const packets = [];
const expected = [];
for (const intent of ['greeting', 'schedule', 'clinical', 'delivery', 'product', 'category', 'catalog', 'services']) {
  const context = {intent, status: 200, engine: 'rules', text: intent, message: intent, q: '', species: ''};
  const plan = {path: ['product','category','catalog'].includes(intent) ? '/api/vet/products' : intent === 'services' ? '/api/vet/services' : '/api/vet/schedule', reuseProduct: false, alternative: ''};
  const response = plan.path === '/api/vet/schedule' ? schedule
    : plan.path === '/api/vet/products' ? {data:[{name:'Dog Chow adulto',sku:'FIXTURE-1',price:'S/ 3.00',price_number:'3.00',stock:7,available:true,url:'/producto/fixture',category:'Alimentos'}],meta:{total:1,catalog_is_example:true}}
    : {data: []};
  const get = name => ({first: () => ({json: name === 'Recibir consulta' ? context : name === 'Ver horarios y contacto' ? schedule : {...context,...plan}})});
  expected.push(originalFormat(get, {first: () => ({json: response})})[0]);
  contexts.push(context); packets.push({json:{contact: schedule, response, plan}});
}
for (let i=0; i<contexts.length; i++) {
  const actual = prepared(() => ({all: () => [{json: contexts[i]}]}), {all: () => [packets[i]]})[0].json;
  assert.deepEqual(actual.body, expected[i].json.body);
  if (contexts[i].intent === 'product') { assert(actual.body.reply.includes('3.00')); assert(actual.body.reply.includes('7')); }
}
const combine = new Function('$input', fs.readFileSync(path.join(root, 'n8n/code/combine.js'), 'utf8'));
const actual = prepared(() => ({all: () => contexts.slice(0,2).map(json => ({json}))}), {all: () => packets.slice(0,2)})[0].json;
assert.deepEqual(actual.body, combine({all: () => expected.slice(0,2)})[0].json.body);
assert(actual.skipAi, 'Una consulta doble conserva las dos respuestas verificadas');
const unavailable = prepared(() => ({all: () => [{json:contexts[4]}]}), {all: () => [{json:{error:'fixture'}}]})[0].json;
assert.equal(unavailable.status,503);
assert.equal(unavailable.skipAi,true);
console.log('OK: 8 intenciones conservadas, consulta doble y fallo de Drupal sin inventar datos');
const errorFlow = JSON.parse(fs.readFileSync(path.join(root,'n8n/workflows/chat-errores.json'),'utf8'));
assert.equal(errorFlow.nodes.length,2);
const errorExpr=errorFlow.nodes.find(n=>n.name==='Avisar fallo por Telegram').parameters.text;
const directError=new Function('$input','return ('+errorExpr.slice(3,-2).trim()+');');
const oldError=new Function('$input',fs.readFileSync(path.join(root,'n8n/code/workflow-error.js'),'utf8'));
for(const event of [{},{execution:{id:123,lastNodeExecuted:'<script>bad</script>',error:{name:'timeout',message:'secret-fixture'}}},{trigger:{error:{node:{name:'Datos'}}}}]) {
 const input={first:()=>({json:event})};
 assert.equal(directError(input),oldError(input)[0].json.text);
 assert(!directError(input).includes('secret-fixture'));
}
console.log('OK: errores en 2 nodos, mismo aviso sanitizado y sin detalles sensibles');
