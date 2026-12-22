# Revisión de compra y diseño — 22/12/2026

Se contrastaron los diez puntos recibidos con el código y la web pública, usando sesiones nuevas de invitado. Los cambios conservan las fotografías, el orden de las secciones y las animaciones existentes.

| Punto | Resultado y actuación |
| --- | --- |
| 1. Confirmación al agregar | El panel lateral ya estaba publicado y abrió correctamente desde catálogo y ficha. Se verificaron aviso de agregado, contenido, total y enlaces para continuar. Se conserva la protección contra envíos repetidos. |
| 2. Cantidades y totales | Se reprodujo el desfase: 3 × S/ 219.90 mostraba S/ 659.70; cambiar a 2 sin actualizar llevaba S/ 439.80 al checkout. Ahora cambiar la cantidad marca el total como pendiente, bloquea avanzar y envía una sola actualización al salir del campo. Se reemplaza el formulario con los importes calculados por Commerce. |
| 3. Botones móviles | Con JavaScript se muestra únicamente «Finalizar compra» como acción principal. «Actualizar carrito» queda disponible como recuperación si falla la red y como alternativa secundaria sin JavaScript. La validación del servidor impide continuar con cantidades distintas de las revisadas. |
| 4. Checkout vacío | `/checkout` ya redirigía correctamente a `/cart`; no se reprodujo el 403 en esa ruta. Ahora la recuperación muestra el mensaje explícito «Tu carrito está vacío». Se mantienen los permisos sobre pedidos privados y enlaces de otros compradores. |
| 5. Medio por defecto | Las opciones se ordenan: recoger, Yape, otros pagos y finalmente pasarelas de prueba. En compras nuevas se selecciona recoger. Se respeta una selección anterior explícita y no se alteran pagos pendientes. Mercado Pago conserva su etiqueta de pruebas. |
| 6. Acceso de clientes | Para visitantes, el enlace se llama «Clientes». El login explica que se puede comprar como invitado e incluye enlace a la tienda. No se abrió el registro público ni se cambiaron permisos de cuentas. |
| 7. Búsqueda del bot | El peso del paciente se separa del nombre comercial. La consulta de Bravecto para un perro de 15 kg devuelve la presentación publicada de 10–20 kg y pregunta si es la buscada, con precio/stock de Drupal. Una búsqueda no resuelta pide aclaración en vez de afirmar que no hay producto. El primer enlace lleva al formulario de compra; no agrega mediante un GET ni decide una dosis. |
| 8. Chat superpuesto | El widget no se renderiza en carrito ni checkout. El carrito utiliza además el pie compacto. En otras páginas conserva su comportamiento. |
| 9. SEO y compartir | Sitemap XML dinámico de páginas publicadas y accesibles anónimamente, referencia en robots.txt y metadatos de productos renderizados en servidor: descripción, Open Graph con nombre/precio/imagen y JSON-LD Product/Offer con precio, moneda y disponibilidad. No se incluyen pedidos ni productos retirados. |
| 10. Jerarquía de tienda | «Ver tienda» es la acción principal de portada. En catálogo, producto, carrito y checkout se retira el botón destacado de cita del encabezado y se refuerza el acceso al carrito. La fotografía de portada se conserva; no se sustituyó por otra imagen sin acordarlo. |

## Evidencia

- Pruebas reales de carrito: 3 unidades → S/ 659.70; 2 unidades → S/ 439.80, coincidente en checkout.
- Prueba sin JavaScript: editar y continuar queda bloqueado hasta actualizar y revisar el total.
- Pruebas de red: una actualización por interacción, bloqueo de checkout durante el guardado, recuperación explícita tras respuesta incierta y conservación de foco de teclado.
- Las cinco regresiones del panel lateral pasan: resumen fallido, respuesta POST perdida, rechazo, envío repetido y éxito, sin repetir automáticamente el POST.
- Consulta real de Bravecto verificada con `noAi=true` y con la configuración normal del chat.
- Sitemap: 75 URLs públicas responden 200; las 60 fichas de producto incluyen los metadatos y JSON-LD esperados. Producto retirado 84 y rutas privadas excluidos.
- Navegador Brave/Chromium automatizado: escritorio 1440 y móvil 390; sin desbordamiento en las pantallas de compra comprobadas. Se observó una cancelación nativa de ViewTransition durante navegación automatizada rápida; no se modificaron las animaciones existentes.
- No se completaron pedidos, realizaron cargos ni enviaron datos de contacto durante estas comprobaciones. Los carritos de prueba pertenecen a sesiones aisladas; las cantidades no reservan existencias.

Pruebas permanentes: `tests/cart-update-browser.cjs`, `tests/chat-product-weight.cjs`, `tests/store-recovery-browser.cjs`, `tests/checkout-local-changes.php`, regresiones de reclamos, reservas y estructura n8n.

El marcado no garantiza que un buscador o WhatsApp actualicen inmediatamente su presentación. No se ejecutó una validación externa de resultados enriquecidos ni se envió el sitemap a una cuenta de Search Console. Referencias: [Google Product](https://developers.google.com/search/docs/appearance/structured-data/product-snippet), [protocolo sitemap](https://www.sitemaps.org/protocol.html).

Respaldo principal del despliegue: `/opt/balto-veterinaria/backups/store-review-nRiUDfEA`. Los ajustes posteriores de foco tienen respaldo independiente.

Se vaciaron las tres sesiones aisladas utilizadas en la revisión. El stock del producto de comprobación permaneció en 13 unidades. La actualización conserva el foco de teclado y los errores de transporte muestran un mensaje de recuperación en español.

Último respaldo de JavaScript y versión de biblioteca: `/opt/balto-veterinaria/backups/store-focus-BA2I0ojy`.
