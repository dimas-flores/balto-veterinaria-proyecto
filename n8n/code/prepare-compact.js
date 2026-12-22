// Cada respuesta HTTP corresponde a la consulta de entrada del mismo índice.
// Las funciones de formato y combinación existentes siguen siendo la fuente única.
const contexts = $('Revisar qué pide el cliente').all().map(item => item.json);
const answers = $input.all().map((item, index) => {
  const context = contexts[index];
  if (!context) throw new Error('Falta el contexto de la consulta');
  const packet = item.json;
  const contact = packet.contact ?? {};
  const plan = {...context, ...(packet.plan ?? {path: '/api/vet/products', reuseProduct: false, alternative: ''})};
  const lookup = name => ({first: () => ({json: name === 'Recibir consulta' ? context : name === 'Ver horarios y contacto' ? contact : plan})});
  const input = {first: () => ({json: packet.response ?? {}})};
  return (($, $input) => {
__FORMAT_CODE__
  })(lookup, input)[0];
});
const combined = (($input) => {
__COMBINE_CODE__
})({all: () => answers});
if (!combined.length) throw new Error('No se pudo preparar una respuesta');
const output = combined[0].json;
output.context = contexts[0];
output.skipAi = answers.length !== 1 || output.status !== 200 || contexts.some(c => c.noAi || c.urgent || c.medicationConcern)
  || ['payments', 'complaint', 'off_topic', 'assistant_privacy', 'acknowledgment', 'delivery', 'product', 'category', 'catalog'].includes(output.body.intent);
return [{json: output}];
