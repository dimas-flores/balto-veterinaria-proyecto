-- Consultas de lectura para la exposición. Ejecutar dentro de la BD de Drupal.
-- Confirmar nombres y columnas con SHOW/DESCRIBE en la instalación elegida.
SELECT DATABASE() AS base_actual;
SHOW TABLES LIKE 'commerce_%';

-- Estructura: claves, tipos de datos y nulabilidad.
DESCRIBE commerce_product_field_data;
DESCRIBE commerce_product_variation_field_data;
DESCRIBE commerce_order;
DESCRIBE commerce_order_item;
DESCRIBE commerce_payment;

-- Productos: información traducible del producto comercial.
SELECT product_id, title, status
FROM commerce_product_field_data LIMIT 10;

-- Variaciones: cada presentación tiene SKU, precio y moneda propios.
SELECT variation_id, product_id, sku, price__number, price__currency_code
FROM commerce_product_variation_field_data LIMIT 10;

-- Relación de uno a muchos: producto -> variaciones.
SELECT p.product_id, p.title, v.variation_id, v.sku,
       v.price__number, v.price__currency_code
FROM commerce_product_field_data p
JOIN commerce_product_variation_field_data v
 ON v.product_id = p.product_id AND v.langcode = p.langcode
LIMIT 10;

-- Pedido -> pagos: el estado del pago es distinto del estado del pedido.
SELECT o.order_id, o.order_number, o.state AS estado_pedido,
       o.total_price__number, o.total_price__currency_code,
       p.payment_id, p.state AS estado_pago, p.payment_gateway,
       p.amount__number, p.amount__currency_code
FROM commerce_order o
LEFT JOIN commerce_payment p ON p.order_id = o.order_id
ORDER BY o.order_id DESC LIMIT 15;

-- Líneas del pedido: producto comprado, cantidad y precio guardado al comprar.
SELECT order_item_id, order_id, purchased_entity, quantity,
       unit_price__number, total_price__number
FROM commerce_order_item ORDER BY order_item_id DESC LIMIT 10;

-- Inventario: descubrir tablas reales antes de explicar su almacenamiento.
SHOW TABLES LIKE '%stock%';
-- Luego usar DESCRIBE nombre_de_tabla; no asumir un saldo editable en productos.
