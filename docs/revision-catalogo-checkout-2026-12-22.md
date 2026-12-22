# Segunda revisión de catálogo, ficha y checkout

Cambios aplicados sobre la revisión del usuario del 22/12/2026, conservando la portada y sus efectos.

- **Catálogo:** filtros horizontales en escritorio y plegables en móvil, botón Aplicar secundario, imágenes contenidas sobre fondo blanco, cuatro columnas en escritorio amplio y tarjetas horizontales en móvil. A 1512 × 768 la primera fila pasa de 511 a 292 px por tarjeta; nombre, precio y botón de compra quedan dentro de la pantalla. En anchuras intermedias se muestran tres columnas.
- **Imágenes:** se retiró el rótulo «Imagen del producto» y se reemplazaron tres imágenes importadas con logos de otra tienda: Canbo Cordero adulto, Canbo Urinary y Drontal Puppy. Los recursos proceden de las páginas/fichas del fabricante; no se redibujaron envases ni se alteraron sus etiquetas. Una foto cargada posteriormente por BALTO tiene prioridad sobre estos reemplazos.
- **Datos de producto:** marca, contenido o talla se muestran cuando están identificados en el título o la ficha verificada. El rango de peso de Bravecto se identifica como rango del paciente y no como peso del envase. Retiro y dirección aparecen junto al formulario de compra. Hay composición documentada para los dos Canbo indicados y principios activos de Drontal Puppy, con enlaces a las fuentes. **La composición del resto sigue pendiente de etiquetas/fichas verificadas**; se ofrece un enlace contextual para solicitarla. No se completaron ingredientes ni marcas desconocidas con suposiciones.
- **Chat:** en catálogo y ficha se abre desde un enlace de ayuda y devuelve el foco al cerrarse. Su lanzador flotante ya no cubre los controles de compra. Carrito y checkout conservan el chat oculto. Se eliminó la coletilla «Productos, precios y existencias de ejemplo» de las respuestas; se conservan los indicadores técnicos del catálogo y las advertencias veraces de pago de pruebas.
- **Totales:** se presenta un único total sin subtotal redundante cuando no hay ajustes. Si existen ajustes, se conservan subtotal, detalle y total; no se ocultan cargos ni descuentos.
- **Cantidad y eliminación:** controles −/+ en el carrito con recálculo del servidor. Eliminar pide confirmación. Cancelar no debe llegar a la protección de Drupal contra envíos repetidos, para permitir continuar después al checkout.
- **Checkout:** progreso de tres etapas, dirección y horario de retiro en la revisión, aviso ámbar retirado de los pasos y aceptación obligatoria de condiciones antes de confirmar. La aceptación se registra con fecha y versión en los datos del pedido cuando se envía la revisión.

## Comprobaciones

- Navegador Brave/Chromium automatizado: catálogo a 1512, 1024, 768 y 390 px; sin desbordamiento horizontal en esas comprobaciones.
- Producto: imagen oficial, especificaciones, retiro, ausencia del rótulo y apertura/cierre accesible del chat. Validación especial de que el rango de peso no se convierta en peso del paquete y una foto subida por BALTO se conserve.
- Carrito: aumentar y disminuir cantidades recalcula correctamente; cancelar Eliminar deja la línea intacta. Regresión específica de cancelar y después continuar al checkout.
- Revisión: dirección visible, etapa actual indicada, un solo total, casilla obligatoria y navegación de regreso. No se envió la confirmación final.
- Validación Drupal con formulario aislado: ausencia de aceptación rechazada por el servidor; aceptación marcada válida. La prueba no usa el submit real de un pedido.
- Renderizado de totales con y sin ajuste: desglose preservado cuando existe un ajuste real.
- Las 75 URLs del sitemap siguen accesibles, con metadatos y JSON-LD en las 60 fichas de producto.

Pruebas permanentes: `tests/product-details.php`, `tests/cart-remove-browser.cjs`, `tests/cart-update-browser.cjs`, `tests/store-refinement-drupal.php`, más las regresiones anteriores de carrito, checkout y bot.

No se realizaron cargos ni se completaron pedidos. Las pruebas de compra usan sesiones aisladas y datos ficticios de contacto.

## Fuentes de las tres fichas enriquecidas

- [Canbo Cordero adulto](https://www.canbo.pe/perros/alimento-extruido-adultos-razas-medianas-y-grandes-bolsa-cordero/).
- [Canbo Urinary](https://www.canbo.pe/gatos/alimento-extruido-urinary-health-gatos-adultos-de-1-7-anos-bolsa-formula-super-premium/).
- [Elanco, ficha Drontal](https://assets.elanco.com/8e0bf1c2-1ae4-001f-9257-f2be3c683fb1/ec9cc88c-7986-43a6-b289-07a22f001668/Drontal.pdf).
- [Ficha Drontal Puppy, recurso de imagen](https://assets-us-01.kc-usercontent.com/8e0bf1c2-1ae4-001f-9257-f2be3c683fb1/8af264b1-2559-45ec-8e3c-c862c58ae0b3/Drontal%20Fichas%20T%C3%A9cnicas.pdf). Imagen embebida extraída sin alterar el envase.

Respaldos: `/opt/balto-veterinaria/backups/shop-refinement-Ug3GOpxw` y `/opt/balto-veterinaria/backups/shop-refinement-2jn1CqIe`.

Cierre de verificación: la secuencia completa de cancelar Eliminar → modificar cantidades → checkout → revisión pasó en la web publicada. Se comprobó también Eliminar aceptado y se vaciaron las dos sesiones aisladas con datos ficticios de esta ronda. El stock del producto de comprobación permaneció en 13 unidades. La confirmación final del pedido nunca se envió.
