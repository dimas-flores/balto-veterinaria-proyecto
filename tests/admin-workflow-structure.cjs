// Simula el arranque: no conecta a Telegram, Drupal ni Docker.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = name => JSON.parse(fs.readFileSync(path.join(root, 'n8n/workflows', name+'.json'), 'utf8'));
const sources = [read('bot'),read('pedidos')];
const combined = read('admin-telegram');
assert.equal(combined.id, 'baltoBot');
assert.equal(combined.nodes.length,14);
const removed=new Set(['¿Pago coordinado?','Avisar con botón de pago','¿Confirmación de pago?','¿Aviso revisado?','Solo mi chat','Elegir comando','Leer stock','Leer pedidos','Armar mensaje','Filtrar stock bajo','Formatear respuesta','Avisar stock bajo','Responder','Responder revisada']);
const rerouted=new Set([...removed,'Armar mensaje','Solo mi chat','Mensaje de Telegram','Interpretar','Leer productos','Registrar pago en Drupal','Responder al botón','¿Guardado en Drupal?','Recibir pedido']);
for(const source of sources) {
 for(const node of source.nodes) {
  if(removed.has(node.name) || ['Interpretar','Responder al botón','¿Guardado en Drupal?'].includes(node.name)) continue;
  const actual = combined.nodes.find(n => n.name === node.name);
  assert(actual, node.name);
  const original = {...node}, copy = {...actual};
  delete original.position;delete copy.position;
  if(node.name==='Avisar por Telegram') { delete copy.parameters;delete original.parameters; }
  assert.deepEqual(copy, original, 'Conservar lógica y credenciales de '+node.name);
 }
 for(const [name, edges] of Object.entries(source.connections)) if(!rerouted.has(name)) assert.deepEqual(combined.connections[name],edges);
}
const triggers = combined.nodes.filter(n => /(?:telegramTrigger|scheduleTrigger|webhook)$/.test(n.type));
assert.equal(triggers.length,3);
assert.equal(combined.nodes.find(n=>n.name==='Recibir pedido').parameters.authentication,'headerAuth');
for(const enabled of [false,true]) for(const https of [false,true]) {
 const env={CHAT_ALLOWED_ORIGIN:'http://localhost:8080',DRUPAL_BASE_URL:'http://localhost:8080',VET_API_KEY:'fixture'.repeat(8),
  TELEGRAM_BOT_TOKEN:enabled?'fixture':'',TELEGRAM_CHAT_ID:enabled?'123':'',BALTO_N8N_SECRET:enabled?'fixture'.repeat(8):'',WEBHOOK_URL:https?'https://example.invalid/':'http://localhost:5678/'};
 const writes={};
 vm.runInNewContext(fs.readFileSync(path.join(root,'scripts/n8n-prepare.cjs'),'utf8'),{
  process:{env},URL,Buffer,
  require:name=>name==='node:fs'?{
   readFileSync:p=>fs.readFileSync(path.join(root,'n8n',p.replace(/^\//,'')),'utf8'),
   writeFileSync:(p,data)=>{writes[p]=data;},
  }:require(name),
 });
 const flow=JSON.parse(writes['/tmp/balto-bot.json']);
 const adminCredential=JSON.parse(writes['/tmp/balto-credentials.json']).find(c=>c.id==='baltoAdminApi');
 assert.deepEqual(JSON.parse(adminCredential.data.json).headers,{'X-API-KEY':env.VET_API_KEY,'X-Balto-Secret':enabled?env.BALTO_N8N_SECRET:'disabled'});
 assert.equal(writes['/tmp/balto-bot-enabled'],enabled?'1':'0');
 assert.equal(flow.nodes.find(n=>n.type.endsWith('telegramTrigger')).disabled,!(enabled&&https));
 const names=new Set(flow.nodes.map(n=>n.name));
 const webhookKeys=[];
 for(const n of flow.nodes) {
  if(n.type.endsWith('.webhook')) webhookKeys.push(n.parameters.httpMethod+' '+n.parameters.path);
  if(n.type.endsWith('.code'))new Function('$','$input',n.parameters.jsCode);
 }
 assert.equal(new Set(webhookKeys).size,webhookKeys.length);
 for(const [src, outputs] of Object.entries(flow.connections)) {
  assert(names.has(src));
  for(const branch of outputs.main)for(const edge of branch)assert(names.has(edge.node));
 }
 console.log(`OK: administración Telegram configurado=${enabled}, HTTPS=${https}; ramas, accesos y botones conservados`);
}
const startup=fs.readFileSync(path.join(root,'scripts/n8n-start.sh'),'utf8');
assert(!startup.includes('publish:workflow --id=baltoPedidos;'));
assert(startup.indexOf('unpublish:workflow --id=baltoPedidos')<startup.indexOf('publish:workflow --id=baltoBot;'));
console.log('OK: un solo propietario del webhook de pedidos; sin publicar el flujo anterior');

const find=(flow,name)=>flow.nodes.find(n=>n.name===name);
const evalExpression=(expr,$json)=>new Function('$json','return ('+expr.slice(3,-2).trim()+');')($json);
const action=find(combined,'Elegir acción del dueño').parameters.output;
for(const data of ['', 'revisada', 'confirmar_pago:1', 'confirmar_pago:0', 'confirmar_pago:123456', 'confirmar_pago:1 OR 1=1', 'confirmar_pago:-1']) {
 const input={callback_query:{data}};
 const oldConfirm=find(sources[0],'¿Confirmación de pago?').parameters.conditions.conditions[0].leftValue;
 const oldReview=find(sources[0],'¿Aviso revisado?').parameters.conditions.conditions[0].leftValue;
 const expected=evalExpression(oldConfirm,input)?0:evalExpression(oldReview,input)?1:3;
 assert.equal(evalExpression(action,input),expected);
}
const sender=find(combined,'Avisar por Telegram').parameters;
assert.equal(evalExpression(sender.replyMarkup,{canConfirm:true}),'inlineKeyboard');
for(const canConfirm of [false,undefined,null,'true'])assert.equal(evalExpression(sender.replyMarkup,{canConfirm}),'none');
assert.deepEqual(sender.inlineKeyboard,find(sources[1],'Avisar con botón de pago').parameters.inlineKeyboard);
assert.equal(combined.connections['Preparar mensaje'].main[0][0].node,'Avisar por Telegram');
console.log('OK: decisión unificada equivale a las anteriores; teclado solo para confirmación autorizada');
for(const key of ['resource','operation','chatId','text','additionalFields']) {
 assert.deepEqual(sender[key],find(sources[1],'Avisar por Telegram').parameters[key]);
}

// Probar la autorización antes de permitir consultas o cambios de pagos.
const parserSource=find(combined,'Interpretar').parameters.jsCode.replaceAll('__TELEGRAM_CHAT_ID__','123');
const parse=new Function('$input',parserSource);
const parseOld=new Function('$input',find(sources[0],'Interpretar').parameters.jsCode);
const events=[
 {message:{chat:{id:123},text:'/stock dog chow'}},
 {message:{chat:{id:123},text:'/pedidos'}},
 {message:{chat:{id:123},text:'hola'}},
 {message:{chat:{id:456},text:'/pedidos'}},
 {callback_query:{data:'confirmar_pago:1',from:{id:123},message:{chat:{id:123,type:'private'}}}},
 {callback_query:{data:'confirmar_pago:1',from:{id:456},message:{chat:{id:123,type:'private'}}}},
 {callback_query:{data:'confirmar_pago:1',from:{id:123},message:{chat:{id:123,type:'group'}}}},
];
const auth=find(sources[0],'Solo mi chat').parameters.conditions.conditions[0].leftValue;
for(const event of events) {
 const input={first:()=>({json:event})};
 const allowed=evalExpression(auth,event)==='123';
 const output=parse(input);
 assert.equal(output.length,allowed?1:0);
 if(allowed) {
  assert.deepEqual(output[0].json,{...event,...parseOld(input)[0].json});
 }
}
const reader=find(combined,'Consultar tienda');
assert.equal(reader.parameters.genericAuthType,'httpCustomAuth');
assert.equal(reader.credentials.httpCustomAuth.id,'baltoAdminApi');
for(const cmd of ['stock','pedidos']) {
 const lookup=()=>({first:()=>({json:{cmd,arg:'fixture'}})});
 const evaluate=new Function('$','return ('+reader.parameters.url.slice(3,-2).trim()+');');
 assert.equal(evaluate(lookup),find(sources[0],cmd==='stock'?'Leer stock':'Leer pedidos').parameters.url);
 const branch=evalExpression(action,{cmd});assert.equal(branch,2);
 const pagination=reader.parameters.options.pagination.pagination;
 const done=new Function('$','$response','return ('+pagination.completeExpression.slice(3,-2).trim()+');');
 assert.equal(done(lookup,{body:{data:Array(50).fill({})}}),cmd!=='stock');
 assert.equal(done(lookup,{body:{data:[]}}),true);
}
assert.equal(evalExpression(action,{cmd:'ayuda'}),3);
console.log('OK: dueño autorizado, callbacks falsificados rechazados, consultas y paginación conservadas');

const replace=code=>code.replaceAll('__STOCK_THRESHOLD__','5').replaceAll('__TELEGRAM_PAYMENT_BUTTON__','enabled');
const sharedCode=new Function('$','$input',replace(find(combined,'Preparar mensaje').parameters.jsCode));
const sampleRows=[{name:'Producto <ejemplo>',sku:'FIX-1',stock:2},{name:'Otro',sku:'FIX-2',stock:8}];
for(const mode of ['pedido','stock_diario','comando_stock','comando_pedidos','ayuda']) {
 const command={cmd:mode==='comando_stock'?'stock':mode==='comando_pedidos'?'pedidos':'ayuda',arg:''};
 const lookup=name=>({isExecuted:name==='Recibir pedido'?mode==='pedido':mode.startsWith('comando_')||mode==='ayuda',first:()=>({json:command})});
 const rows=mode==='pedido'?[{json:{body:{event:'placed',order_number:'123',order_id:123,payment_gateway:'yape_coordinado',currency:'PEN',total:'3',items:[]}}}]:[{json:{data:sampleRows}}];
 const input={all:()=>rows,first:()=>rows[0]};
 const original=mode==='pedido'?find(sources[1],'Armar mensaje'):mode==='stock_diario'?find(sources[1],'Filtrar stock bajo'):find(sources[0],'Formatear respuesta');
 const expected=new Function('$','$input',replace(original.parameters.jsCode))(lookup,input);
 assert.deepEqual(sharedCode(lookup,input),expected);
}
const callbackText=find(combined,'Responder al botón').parameters.additionalFields.text;
const updateRoute=find(combined,'¿Guardado en Drupal?').parameters.output;
for(const data of ['revisada','confirmar_pago:123'])for(const status of ['confirmed','already_paid','error']) {
 const lookup=name=>({first:()=>({json:name==='Mensaje de Telegram'?{callback_query:{data}}:{status}})});
 const evaluate=expr=>new Function('$','return ('+expr.slice(3,-2).trim()+');')(lookup);
 const text=evaluate(callbackText);
 const route=evaluate(updateRoute);
 if(data==='revisada') {assert.equal(text,'Marcada como revisada.');assert.equal(route,1);}
 else if(status==='error') {assert(text.includes('No se pudo'));assert.equal(route,2);}
 else {assert.equal(text,'Pago confirmado en la tienda.');assert.equal(route,0);}
}
console.log('OK: formato compartido idéntico en cinco casos; botones mantienen pago confirmado, rechazado y aviso revisado');
