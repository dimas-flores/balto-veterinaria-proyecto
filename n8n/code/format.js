const context = $('Recibir consulta').first().json;
const contactResponse = $('Ver horarios y contacto').first().json;
const business = contactResponse.data;
const plan = $('Elegir qué buscar').first().json;
const response = plan.path === '/api/vet/schedule'
  ? contactResponse
  : plan.reuseProduct ? context.initialProduct : $input.first().json;
const publicBase = '__BALTO_ORIGIN__'; // n8n-prepare.cjs pone aquí DRUPAL_BASE_URL.
let status = context.status;
let reply = '';
let facts = ''; // Datos completos para que Gemini elija qué responder; no se envían al cliente.
let links = [];
let productContext = {};
let refineBy = '';
const contact = business?.whatsapp ? `Puede escribirnos al WhatsApp ${business.whatsapp} para consultas o citas.` : '';
const cleanUrl = (url, allowedExternal = false) => {
  if (typeof url !== 'string') return '';
  if (url.startsWith('/') && !url.startsWith('//')) return publicBase + url;
  if (allowedExternal && /^https:\/\/wa\.me\/[0-9]+(?:\?|$)/.test(url)) return url;
  return '';
};
if (context.intent === 'clinical') {
  if (context.urgent) {
    const number = business?.whatsapp || '986 866036';
    const hospitalization = business?.hospitalization || '24 horas';
    reply = `Entiendo su preocupación. Es una urgencia. Llámenos ya al ${number}. Hospitalización: ${hospitalization}. Si no puede comunicarse, acuda de inmediato al centro veterinario más cercano.`;
    links.push({ label: 'Escribir a BALTO por WhatsApp', url: 'https://wa.me/51986866036' });
  } else if (context.clinicalFollowUp) {
    reply = 'Gracias por contarme más. ¿Qué síntomas observa y desde cuándo comenzaron? Si le cuesta respirar, no puede orinar, convulsiona o no responde, busque atención veterinaria inmediata.';
  } else if (context.medicationConcern) {
    reply = 'No administre ese medicamento sin indicación veterinaria. Puede ser peligroso para su mascota. Llame a BALTO al ' + (business?.whatsapp || '986 866036') + ' para una evaluación.';
  } else if (context.reportsCough) {
    const question = context.species ? '¿Desde cuándo tiene tos?' : '¿Es un perro o un gato?';
    reply = 'Entiendo que le preocupe la tos de su mascota. Escríbanos o llámenos para que nuestro equipo veterinario la evalúe. ' + question;
  } else {
    reply = 'Entiendo su preocupación. ¿Qué síntomas tiene su mascota, desde cuándo y respira con normalidad? Puede escribirnos o llamarnos al ' + (business?.whatsapp || '986 866036') + ' para coordinar una evaluación. Si le cuesta respirar, no puede orinar, convulsiona o no responde, busque atención veterinaria inmediata.';
  }
  const phone = business?.phone_url || (context.urgent ? 'tel:+51986866036' : '');
  if (typeof phone === 'string' && /^tel:\+?\d+$/.test(phone)) links.push({ label: 'Llamar a BALTO', url: phone });
}
else if (context.intent === 'complaint') {
  const suppliedOrder = /\bpedido\s*(?:(?:numero|nro|n)[.°º#\s]*)?\d{1,12}\b/.test(context.text || '')
    || /^#?\s*\d{1,12}[.!\s]*$/.test(context.text || '');
  reply = 'Lamento lo ocurrido. ' + (suppliedOrder ? 'Gracias por indicar su pedido. ' : '¿Me comparte su número de pedido? ')
    + 'Para revisar su reclamo, escríbanos al WhatsApp 986 866036 o acérquese a la tienda BALTO. Nuestro equipo le ayudará a revisar el caso.';
  links.push({label: 'Atender mi reclamo por WhatsApp', url: 'https://wa.me/51986866036'});
}
else if (context.intent === 'assistant_ai') reply = '¡Sí! Soy el asistente virtual de BALTO. Puedo conversar con usted y ayudarle con productos, horarios, servicios y citas.';
else if (context.intent === 'assistant_limits') reply = 'No reemplazo al veterinario ni hago diagnósticos. Para una evaluación con nuestro equipo, puede elegir un turno desde este chat o llamarnos.';
else if (context.intent === 'assistant_privacy') reply = 'No necesito datos personales para ayudarle. Por favor, no los comparta en el chat.';
else if (context.intent === 'assistant_creator') reply = 'Soy el asistente virtual desarrollado para BALTO Veterinaria en Juliaca.';
else if (context.intent === 'identity') {
  reply = context.asksCapabilities
    ? '¡Claro! Puedo ayudarle a buscar productos y precios, revisar disponibilidad, conocer servicios y horarios o coordinar una cita. Cuénteme qué necesita para su mascota 🐾'
    : '¡Hola! Soy el asistente virtual de BALTO Veterinaria en Juliaca 🐾 ¿Busca algo para su mascota o quiere saber sobre nuestros servicios?';
}
else if (context.intent === 'pet_care') reply = `¡Con gusto le ayudo con su mascota! Para orientarle, cuénteme si es perro o gato, qué edad tiene y qué aspecto de su cuidado le preocupa. Si necesita una indicación para su caso, nuestro equipo veterinario puede evaluarla${business?.whatsapp ? ' por WhatsApp al ' + business.whatsapp : ''}.`;
else if (context.intent === 'greeting') reply = '¡Hola! 🐾 Soy el asistente de BALTO. ¿En qué puedo ayudarle hoy con su mascota? Puede preguntarme por productos, servicios, horarios o citas.';
else if (context.intent === 'acknowledgment') reply = '¡Perfecto! Si le surge otra pregunta sobre su mascota o BALTO, aquí estoy 🐾';
else if (context.intent === 'off_topic') reply = '¡Con gusto converso con usted! Aquí puedo ayudarle con su mascota y con la tienda BALTO. ¿Qué le gustaría saber?';
else if (context.intent === 'unknown') reply = 'Quiero ayudarle bien 😊 ¿Puede contarme un poco más? Puede preguntarme por un producto, el cuidado de su mascota, nuestros servicios o una cita.';
else if (!business || !response.data) {
  status = 503;
  reply = 'No puedo consultar los datos de BALTO en este momento. Inténtelo de nuevo en unos minutos.';
}
else if (context.intent === 'shopping_advice') {
  reply = '¡Claro! ¿Qué busca para su mascota: alimento, algo para el paseo, higiene o un juguete? Cuénteme qué necesita y le mostraré opciones de la tienda.';
}
else if (context.intent === 'delivery') {
  reply = `Por ahora no hacemos envíos a domicilio. Los pedidos de la tienda se recogen en BALTO${business?.addresses?.[0] ? ': ' + business.addresses[0] : ''}. Puede pagar al recoger o coordinar el pago por Yape.`;
}
else if (context.intent === 'appointment') {
  reply = 'Puedo ayudarle a preparar su solicitud de cita. El equipo de BALTO confirmará la disponibilidad por WhatsApp.';
}
else if (context.intent === 'order_status') {
  reply = 'Si hizo el pedido con una cuenta, inicie sesión y abra la pestaña «Pedidos» para ver su estado. Si compró como invitado, escríbanos por WhatsApp con su número de pedido para que BALTO lo verifique.';
  links.push({label: 'Abrir Mi cuenta', url: cleanUrl('/user')});
}
else if (context.intent === 'payment_receipt') {
  reply = 'Abra la confirmación de su pedido y pulse «Enviar comprobante por WhatsApp». El mensaje incluye el número de pedido y el total. Adjunte la imagen en WhatsApp después de que BALTO le confirme el importe. El envío no confirma el pago automáticamente.';
}
else if (context.intent === 'purchase') {
  reply = `Abra la tienda, elija un producto y agréguelo al carrito. Desde el carrito puede continuar al pedido y revisar las opciones de retiro y pago. ${contact}`;
  links.push({label: 'Ir a la tienda', url: cleanUrl('/tienda')});
}
else if (context.intent === 'parasite_care') {
  reply = 'Si su mascota tiene pulgas o garrapatas, el equipo de BALTO puede orientarle sobre qué producto es adecuado según su especie, edad y peso. Escríbanos por WhatsApp y cuéntenos qué encontró. Si está decaída o se siente mal, solicite una evaluación veterinaria.';
}
else if (context.intent === 'overview') {
  const services = response.data.slice(0, 5).map(service => service.title).join(', ');
  const clinic = services ? `Servicios veterinarios: ${services}.\n` : '';
  reply = `${clinic}En la tienda encontrará alimentos, accesorios y productos de cuidado. También puede elegir un turno desde este chat.`;
  links = [
    { label: 'Ver servicios', url: cleanUrl('/#servicios') },
    { label: 'Ver tienda', url: cleanUrl('/tienda') },
  ];
}
else if (context.intent === 'promotions') {
  reply = 'No tengo promociones registradas para confirmar. Puede revisar los precios en la tienda o consultar las ofertas vigentes por WhatsApp.';
  links = [{ label: 'Ver tienda', url: cleanUrl('/tienda') }];
}
else if (context.intent === 'schedule' && /\bdomingos?\b/.test(context.text || '') &&
  /lunes\s+a\s+s[aá]bado/i.test(business?.consultation_schedule || '')) {
  reply = `El consultorio y la tienda no atienden los domingos; su horario es ${business.consultation_schedule.replace(/[.!?]\s*$/, '')}. ${business.hospitalization ? `La hospitalización funciona ${business.hospitalization}, pero confirme por WhatsApp antes de venir si necesita atención ese día.` : 'Si necesita atención ese día, consulte por WhatsApp antes de venir.'}`;
}
else if (context.intent === 'schedule' && (() => {
  // Responde solo lo que se preguntó: número, dirección u horario. Si no se distingue, se da todo.
  const asked = context.text || '';
  const wantsPhone = /\b(numero|telefono|celular|whatsapp|llamar|llamo|llamarlos|contacto)\b/.test(asked);
  const wantsAddress = /\b(donde|direccion|direcciones|ubicacion|ubicados|queda|quedan|sede|sedes|llegar)\b/.test(asked);
  const wantsHours = /\b(horario|horarios|abren|abre|cierran|atienden|atiende|hora|horas|domingo|domingos|sabado|sabados|lunes|feriado|feriados)\b/.test(asked);
  facts = `Hospitalización: ${business.hospitalization}.\nAtención en tienda/consultorio: ${business.consultation_schedule}\nSedes:\n${(business.addresses || []).map(a => '• ' + a).join('\n')}\nWhatsApp y teléfono: ${business.whatsapp}`;
  if (!wantsPhone && !wantsAddress && !wantsHours) return false;
  const parts = [];
  if (wantsPhone) parts.push(`Claro, nuestro número de WhatsApp es ${business.whatsapp}. Puede escribirnos o llamar a ese mismo número.`);
  if (wantsAddress) parts.push(`Estamos en Juliaca:\n${(business.addresses || []).map(a => '• ' + a).join('\n')}`);
  if (wantsHours) parts.push(`Hospitalización: ${business.hospitalization}.\nAtención en tienda/consultorio: ${business.consultation_schedule}${business.schedule_is_example && !/ejemplo/i.test(business.consultation_schedule) ? ' (horario de ejemplo)' : ''}`);
  reply = parts.join('\n\n');
  return true;
})()) { /* respuesta ya armada */ }
else if (context.intent === 'schedule') {
  reply = `Hospitalización: ${business.hospitalization}.\nAtención en tienda/consultorio: ${business.consultation_schedule}${business.schedule_is_example && !/ejemplo/i.test(business.consultation_schedule) ? ' (horario de ejemplo)' : ''}\nSedes:\n${(business.addresses || []).map(a => '• ' + a).join('\n')}\n${contact}`;
}
else if (context.intent === 'services' && context.mentionsVaccination) {
  const service = response.data.find(item => /vacun/i.test(item.title));
  reply = service
    ? 'Sí, ofrecemos vacunación en BALTO. Para coordinar, puede elegir un turno desde este chat.'
    : 'No puedo confirmar ese servicio con la información publicada. Escríbanos por WhatsApp para verificarlo.';
}
else if (context.intent === 'services') reply = `Nuestros servicios:\n${response.data.map(s => '• ' + s.title + ': ' + s.description).join('\n')}\n${business.service_pricing_note || ''}\n${contact}`;
else if (context.intent === 'payments') {
  const methods = business.payment_methods || 'Consulta los medios disponibles por WhatsApp';
  const webMethods = Array.isArray(business.web_payment_methods) ? business.web_payment_methods.filter(item => typeof item === 'string' && item.trim()) : [];
  const web = webMethods.length ? `En la web puede elegir ${webMethods.join(', ')}.` : 'Consulte en el checkout los medios de pago disponibles.';
  reply = /\byape\b/.test(context.text)
    ? `¡Sí! Aceptamos Yape en el local${business.yape_number ? ' al ' + business.yape_number : ''}. Si compra en la web, coordine primero el total con BALTO antes de pagar.`
    : `¡Claro! En el local puede pagar con ${methods}. ${web} Para Yape coordinado o pago al recoger, confirme disponibilidad e importe con BALTO.`;
}
else if (context.intent === 'service_prices') {
  const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const service = response.data.find(item => {
    const title = normalize(item.title);
    return context.text.includes(title) || (title.includes('vacun') && context.mentionsVaccination) || (title.includes('ecografia') && /\becografias?\b/.test(context.text));
  });
  const available = service ? `Sí, ofrecemos ${service.title.toLowerCase()}. ` : '';
  reply = available + 'El precio de este servicio no está publicado. Escríbanos por WhatsApp para consultar el costo.';
}
else if (context.intent === 'multiple_products') reply = 'Puedo buscar ambos productos. Envíeme uno por mensaje para mostrarle el precio y la disponibilidad de cada uno.';
else if (context.intent === 'categories') reply = `Categorías de la tienda:\n${response.data.map(c => '• ' + c.name).join('\n')}\nDígame el nombre de una categoría o de un producto para consultar precios y existencias.`;
else if (context.intent === 'product_clarification') reply = '¡Claro! ¿De qué producto quiere saber el precio o la disponibilidad? Dígame su nombre o código y lo busco 🐾';
else if (context.shoppingCategory === 'alimentos' && !context.species) {
  reply = '¿Busca alimento para perro o para gato?';
  refineBy = 'species';
  productContext = { productSku: null };
}
else if (['product', 'category', 'catalog'].includes(context.intent)) {
  let products = response.data;
  let weightClarification = false;
  if (context.petWeight > 0 && context.intent === 'product') {
    const matching = products.filter(product => {
      const range = product.name.match(/(\d+(?:[.,]\d+)?)\s*(?:a|–|-)\s*(\d+(?:[.,]\d+)?)\s*kg\b/i);
      return range && context.petWeight >= Number(range[1].replace(',', '.')) && context.petWeight <= Number(range[2].replace(',', '.'));
    });
    if (matching.length) products = matching;
    weightClarification = products.length > 0;
  }
  if (context.size) {
    const [amount, unit] = context.size.split(' ');
    const exactSize = new RegExp('(^|[^0-9])' + amount + '\\s*' + unit + '(?![a-z])', 'i');
    products = products.filter(product => exactSize.test(product.name));
  }
  if (context.intent === 'product' && context.q === 'collar' && !plan.alternative) products = products.filter(product => !/isabelino/i.test(product.name));
  const groups = {otra_especie: /$^/, antiparasitos: /frontline|bravecto|drontal|seresto/i, cachorros: /cachorr|puppy/i, gatitos: /gatit|kitten/i};
  const group = context.productGroup || ({cachorro: 'cachorros', gatito: 'gatitos'}[context.age] ?? '');
  if (Object.hasOwn(groups, group)) products = products.filter(product => groups[group].test(product.name) && (group === 'antiparasitos' || /^alimentos/i.test(product.category || '')));
  if (context.q === 'collar') products = products.filter(product => !/seresto/i.test(product.name));
  const budget = context.shoppingBudget;
  if (budget != null && !context.shoppingCategory) {
    products = products.filter(product => !/^salud\b/i.test(product.category || ''));
  }
  const ranked = budget !== null && budget !== undefined || ['price', 'price_desc'].includes(context.catalogView);
  if (context.catalogView || ranked) products = products.filter(product => product.available);
  if (budget != null) products = products.filter(product => Number.isFinite(Number(product.price_number)) && Number(product.price_number) <= budget);
  const descending = context.catalogView === 'price_desc';
  if (ranked) products.sort((a, b) => (descending ? -1 : 1) * (Number(a.price_number) - Number(b.price_number)));
  const limit = context.resultLimit ?? (ranked ? 3 : group ? 6 : 5);
  productContext = { productSku: products.length === 1 &&
    (response.meta?.total ?? products.length) === 1 ? products[0].sku : null };
  productContext.shoppingProduct = productContext.productSku ? products[0].name : '';
  if (plan.alternative === 'cat_harness') {
    const harness = products.find(product => product.available);
    reply = 'Por ahora no tenemos collares de paseo para gato en el catálogo.';
    if (harness) {
      reply += ` Si busca un accesorio para paseo, tenemos ${harness.name} por ${harness.price}, con ${harness.stock} unidades disponibles.`;
      links.push({label: 'Ver arnés para gato', url: cleanUrl(harness.url)});
    }
  }
  else if (!products.length && budget != null) reply = `No encontré opciones disponibles de hasta S/ ${budget.toFixed(2)} para esa búsqueda. ¿Desea ampliar el presupuesto o ver otras presentaciones?`;
  else if (!products.length && context.catalogView) reply = 'No encontré productos disponibles para esta búsqueda.';
  else if (!products.length) {
    reply = 'No pude identificar esa presentación con la búsqueda. ¿Puede indicarme la marca y la presentación, o revisar las opciones de la tienda?';
    links.push({label: 'Ver otros productos', url: cleanUrl('/tienda')});
  }
  else {
    reply = (weightClarification ? (products.length === 1 ? '¿Se refiere a esta presentación?\n' : '¿Se refiere a alguna de estas presentaciones?\n') : products.length === 1 ? '¡Encontré esta opción! 🐾\n' : '¡Estas son algunas opciones! 🐾\n') + products.slice(0, limit).map(p => p.available ? `• ${p.name} cuesta ${p.price} y hay ${p.stock} ${p.stock === 1 ? 'unidad disponible' : 'unidades disponibles'}.` : `• ${p.name}: sin existencias registradas. Su precio es ${p.price}.`).join('\n');
    if (weightClarification) reply += '\nConfirme con BALTO que sea la presentación indicada para su mascota.';
    if (group === 'antiparasitos') reply += '\nAntes de usarlos, confirme con nuestro equipo cuál corresponde según la especie, edad y peso.';
    if (context.intent === 'catalog') reply = 'Estos son algunos productos de la tienda y sus precios:\n' + reply;
    if (budget != null) reply = `Opciones disponibles de hasta S/ ${budget.toFixed(2)}, de ${descending ? 'mayor a menor' : 'menor a mayor'} precio:\n` + reply;
    else if (ranked) reply = 'Opciones disponibles de ' + (descending ? 'mayor a menor' : 'menor a mayor') + ' precio:\n' + reply;
    if (products.length > limit || !ranked && !group && (response.meta?.total || 0) > limit) reply += `\nPuede consultar el catálogo para ver más opciones.`;
    if (ranked && response.meta?.total > response.meta?.page_size) reply += '\nOrdené los resultados de la primera página.';
    if (!group && context.shoppingCategory === 'alimentos' && !context.age && context.species && !context.catalogView) {
      refineBy = context.species === 'gato' ? 'cat-age' : 'dog-age';
      reply += context.species === 'gato' ? '\n¿Es gatito o adulto?' : '\n¿Es cachorro o adulto?';
    }
    links = products.slice(0, limit).map(p => ({ label: (p.available ? 'Elegir y agregar: ' : 'Ver ') + p.name, url: cleanUrl(p.url + (p.available ? '#balto-product-purchase' : '')) })).filter(l => l.url);
  }
  if (context.intent === 'catalog') {
    links = links.slice(0, 4);
    links.push({ label: 'Ver catálogo completo', url: cleanUrl('/tienda') });
  }
  if (context.shoppingCategory) {
    refineBy ||= 'catalog';
    const query = $('Elegir qué buscar').first().json.path.split('?')[1] || '';
    const filters = [query, context.catalogView || ranked ? 'disponibles=1' : '', ranked ? 'sort=precio_' + (descending ? 'desc' : 'asc') : ''].filter(Boolean);
    links = links.slice(0, 4);
    links.push({ label: 'Ver resultados en la tienda', url: cleanUrl('/tienda' + (filters.length ? '?' + filters.join('&') : '')) });
  }
}
else reply = 'No entendí bien qué necesita. ¿Busca un producto, quiere saber qué servicios ofrecemos o necesita separar una cita?';
if (context.intent === 'assistant_limits' && /^tel:\+?\d+$/.test(business?.phone_url || '')) {
  links.push({label: 'Llamar a BALTO', url: business.phone_url});
}
if (business && status === 200 && !['complaint', 'overview', 'assistant_ai', 'assistant_privacy', 'assistant_creator', 'acknowledgment'].includes(context.intent) && !context.urgent) {
  const appointment = ['appointment', 'parasite_care', 'pet_care'].includes(context.intent);
  let url = cleanUrl(appointment ? business.appointment_url || business.whatsapp_url : business.whatsapp_url, true);
  if (url && !appointment && ['product', 'category', 'delivery'].includes(context.intent)) {
    const message = context.intent === 'delivery' ? 'Hola, ¿hacen entregas a domicilio? Quisiera consultar cobertura y costo.'
      : `Hola, quisiera consultar por ${productContext.shoppingProduct || 'los productos de la tienda'}.`;
    url = url.split('?')[0] + '?text=' + encodeURIComponent(message);
  }
  if (url) links.push({ label: appointment ? 'Separar cita por WhatsApp' : 'Consultar por WhatsApp', url });
}
if (context.productGroup === 'otra_especie') reply = 'Por ahora los productos de la tienda son para perros y gatos. Para otra mascota, consúltenos por WhatsApp.';
return [{ json: { status, facts, body: { reply, notFound: /^(?:No encontré|Por ahora no tenemos)/.test(reply), intent: context.intent, engine: context.engine, links, shoppingSpecies: ['shopping_advice', 'category'].includes(context.intent) ? context.species : '', shoppingCategory: context.shoppingCategory || '', shoppingBudget: context.shoppingBudget ?? null, refineBy, shoppingAge: context.age || '', ...productContext } } }];
