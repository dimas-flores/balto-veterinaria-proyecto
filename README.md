# BALTO Veterinaria

**Tienda virtual con chatbot y automatizaciones para una veterinaria de Juliaca, Perú.**
Catálogo, carrito, pedidos con retiro en tienda, pagos con Mercado Pago y Yape, boleta electrónica de prueba, un asistente de chat que responde con datos reales de la tienda y un bot de Telegram para el dueño. Desplegada en la nube con Docker.

[![Drupal](https://img.shields.io/badge/Drupal-11-0678BE?logo=drupal&logoColor=white)](https://www.drupal.org/)
[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MariaDB](https://img.shields.io/badge/MariaDB-11.4-003545?logo=mariadb&logoColor=white)](https://mariadb.org/)
[![n8n](https://img.shields.io/badge/n8n-automatizaciones-EA4B71?logo=n8n&logoColor=white)](https://n8n.io/)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)](https://docs.docker.com/compose/)
[![AWS](https://img.shields.io/badge/AWS-EC2-FF9900?logo=amazonwebservices&logoColor=white)](https://aws.amazon.com/ec2/)

> Proyecto académico del curso **Negocios Electrónicos**, Universidad Nacional de Juliaca (2026).
> El catálogo, los precios y las existencias son de demostración.

![Portada de la tienda BALTO](docs/portafolio/portada.jpg)

## Demo

- **Tienda:** <https://balto.mijaelflores.dev>
- La tienda corre en un servidor en la nube; si el enlace no abre, el servidor está apagado. Las capturas de abajo muestran cada parte.

## Qué hace

**Para el cliente**
- Catálogo con buscador y filtros por tipo de mascota y categoría, con precio en soles y disponibilidad en tiempo real.
- Carrito y compra con retiro en tienda, como invitado o con cuenta (también con Google).
- Pago con **Mercado Pago**, **Yape con QR** (el cliente sube la captura de su pago), pago al recoger o pago simulado para la demostración.
- Comprobante en PDF y **boleta electrónica de prueba** enviada al entorno beta de SUNAT.
- Seguimiento del pedido: registrado, en preparación, listo para recoger y entregado.
- **Asistente de chat** que responde precios, existencias, horarios y servicios consultando la tienda, y deriva a WhatsApp para citas.
- Diseño propio y adaptable al celular.

**Para el negocio**
- Panel para gestionar productos, existencias, pedidos y datos del negocio, con roles separados para el administrador y el encargado de tienda.
- Revisión de las capturas de Yape: el encargado compara con su app y aprueba o rechaza el pago con un botón.
- **Bot de Telegram** que avisa de pedidos nuevos, revisa el stock bajo cada día y permite confirmar pagos desde el celular.

## Capturas

| Catálogo | Ficha de producto |
|---|---|
| ![Catálogo con filtros](docs/portafolio/catalogo.jpg) | ![Ficha de producto con precio y stock](docs/portafolio/producto.jpg) |

| Asistente de chat | Vista en celular |
|---|---|
| ![Chat respondiendo con datos de la tienda](docs/portafolio/chatbot.jpg) | <img src="docs/portafolio/movil.jpg" alt="Portada en celular" width="260"> |

## Arquitectura

```mermaid
flowchart LR
    Cliente([Cliente]) -->|HTTPS| Caddy[Caddy<br/>proxy y HTTPS]
    Caddy --> Drupal[Drupal 11 + Commerce<br/>PHP 8.4 · Apache]
    Caddy -->|/webhook/chat| n8n[n8n<br/>flujos]
    Drupal --> DB[(MariaDB 11.4)]
    n8n -->|API interna con clave| Drupal
    n8n --> Gemini[Gemini<br/>entender preguntas]
    n8n <--> Telegram[Bot de Telegram<br/>del dueño]
    Drupal --> MP[Mercado Pago]
    Drupal --> SUNAT[SUNAT beta<br/>boleta de prueba]
```

- Todo corre en **un servidor** con **Docker Compose**: cada parte vive en su propio contenedor.
- **Caddy** recibe el tráfico, obtiene los certificados HTTPS automáticamente y reparte las visitas entre la tienda y n8n.
- **MariaDB no está expuesta a internet**; solo la tienda se conecta a ella.
- **n8n** consulta la tienda con una clave interna que el navegador nunca ve. La IA ayuda a entender y redactar, pero **precios, stock y horarios siempre salen de Drupal**.

## Tecnologías

| Área | Tecnología |
|---|---|
| Tienda y panel | Drupal 11, Drupal Commerce 3, Commerce Stock, tema propio en Twig |
| Lenguaje y servidor web | PHP 8.4, Apache |
| Base de datos | MariaDB 11.4 |
| Automatizaciones | n8n, Google Gemini, Telegram Bot API |
| Pagos y facturación | Mercado Pago Checkout Pro, Yape con QR, Greenter (SUNAT beta) |
| Infraestructura | Docker Compose, Caddy, AWS EC2 con Elastic IP, Let's Encrypt |
| Módulos propios | `vet_api`, `vet_theme`, `balto_payments`, `balto_sunat`, `balto_automation` |

## Despliegue

El proyecto se desplegó en **AWS EC2** (instancia t3.medium con Ubuntu e IP elástica) dentro del laboratorio de AWS Academy que pidió el curso, con el dominio `balto.mijaelflores.dev` y HTTPS automático.

Como el laboratorio de AWS Academy es temporal, la tienda se trasladará a un servidor gratuito para que siga en línea como proyecto de portafolio. Al estar todo en Docker Compose, la migración no requiere cambios en el código: se crea el servidor, se levantan los mismos contenedores, se restaura el respaldo de la base de datos y se apunta el dominio a la nueva IP.

## Ejecutarlo en tu computadora

Necesitas Docker con Docker Compose, Git y Python 3.

```bash
git clone https://github.com/dimas-flores/balto-veterinaria-proyecto.git
cd balto-veterinaria-proyecto
python3 scripts/init-env.py   # genera .env con claves nuevas
docker compose up -d
```

Abre la tienda en <http://localhost:8080> y n8n en <http://localhost:5678>. La primera instalación tarda unos minutos. En Windows basta con abrir Docker Desktop y ejecutar `instalar.bat`.

La guía completa (instalación paso a paso, acceso de administrador, solución de problemas y detalle de cada fase) está en [docs/guia-tecnica.md](docs/guia-tecnica.md).

## Autores

| | Nombre | GitHub |
|---|---|---|
| 👤 | **Dimas Mijael Flores Yerba** | [@dimas-flores](https://github.com/dimas-flores) |
| 👤 | **Yords Williams Ccalla Mamani** | [@Yords-Williams](https://github.com/Yords-Williams) |

Curso **Negocios Electrónicos** · Docente: Roel Dante Gomez Apaza · Universidad Nacional de Juliaca.
