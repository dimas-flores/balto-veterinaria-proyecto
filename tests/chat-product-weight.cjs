/** Catalog facts are authoritative; patient weight narrows a question, never a dose. */
const fs = require('node:fs');
const assert = require('node:assert/strict');
const root = require('node:path').resolve(__dirname, '..');
const source = name => fs.readFileSync(root + '/n8n/code/' + name, 'utf8');
const flow = JSON.parse(fs.readFileSync(root + '/n8n/workflows/chatbot.json', 'utf8'));
const prepare = new Function('$', '$input', flow.nodes.find(n => n.name === 'Asistente BALTO · Preparar respuesta').parameters.jsCode);
const fixtures = [
  {name:'Bravecto Perro 4.5 a 10 kg',url:'/product/51',price:'S/ 95.00',price_number:'95.00',stock:12,available:true,sku:'BRAVECTO-S'},
  {name:'Bravecto Perro 10 a 20 kg',url:'/product/52',price:'S/ 115.00',price_number:'115.00',stock:38,available:true,sku:'BRAVECTO-M'},
  {name:'Bravecto Perro 20 a 40 kg',url:'/product/53',price:'S/ 135.00',price_number:'135.00',stock:11,available:true,sku:'BRAVECTO-L'},
];
for (const code of [source('detect.js'), flow.nodes.find(n => n.name === '¿Qué pregunta el cliente?').parameters.jsCode]) {
  const detect = new Function('$input', code);
  for (const message of ['Cuanto cuesta el Bravecto para un perro de 15 kg', 'Bravecto para mi perro que pesa 15 kilos']) {
    const context = detect({first:()=>({json:{body:{message}}})})[0].json;
    assert.equal(context.q,'bravecto');assert.equal(context.petWeight,15);assert.equal(context.intent,'product');
    const result = prepare(()=>({all:()=>[{json:context}]}),{all:()=>[{json:{contact:{data:{}},plan:{path:'/api/vet/products'},response:{data:fixtures,meta:{total:3}}}}]})[0].json;
    assert.equal(result.skipAi,true);
    assert.match(result.body.reply,/Se refiere a esta presentación/i);
    assert.match(result.body.reply,/10 a 20 kg/);assert.match(result.body.reply,/115.00/);assert.match(result.body.reply,/38 unidades/);
    assert.doesNotMatch(result.body.reply,/20 a 40|no tenemos|dosis/i);
    assert.equal(result.body.links[0].url.endsWith('/product/52#balto-product-purchase'),true);
  }
  const context = detect({first:()=>({json:{body:{message:'Cuanto cuesta producto-imposible'}}})})[0].json;
  const result = prepare(()=>({all:()=>[{json:context}]}),{all:()=>[{json:{contact:{data:{}},plan:{path:'/api/vet/products'},response:{data:[],meta:{total:0}}}}]})[0].json;
  assert.match(result.body.reply,/No pude identificar/);
  assert.doesNotMatch(result.body.reply,/no tenemos|agotado/i);
}
console.log('OK: peso del paciente separado, presentación 10–20 kg, precio/stock del catálogo, enlace de compra y aclaración sin negar existencias.');
