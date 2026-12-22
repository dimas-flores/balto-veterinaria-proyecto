# Acceso al editor n8n por IP

Entrada: **https://3.211.103.160/**, sin puerto explícito.

Desde el 22/12/2026 el proxy ya **no** pide autenticación HTTP: el editor queda protegido solo por el inicio de sesión propio de n8n (usar contraseña larga y, si es posible, autenticación en dos pasos). No se cambiaron contraseñas, usuarios ni flujos.

El 22/12/2026 se sustituyó el certificado interno de la entrada por IP por un certificado público de Let's Encrypt. Caddy 2.11.9 usa `tls force_automate`, emisor ACME y perfil `shortlived`. La automatización mantiene la renovación y el volumen persistente de Caddy conserva el estado. El `default_sni` global permanece en la IP pública. La plantilla revisada está en `deploy/caddy-sites/editor-ip.caddy.example`.

Comprobación realizada con validación TLS normal, sin excepciones de confianza: el editor público responde con la pantalla de acceso de n8n. El proceso n8n responde **200** internamente y la tienda conserva **200**. El puerto público 5678 no respondió desde la conexión de comprobación y no se abrió ni se modificaron reglas de AWS.

Respaldo del proxy antes del cambio: `/opt/balto-veterinaria/backups/editor-public-tls-kjpb6cbh`. Incluye configuración privada; no debe publicarse ni copiarse a una carpeta web.

Si EC2 recibe otra IP pública, hay que actualizar la dirección del editor y `default_sni`, validar y recargar Caddy. Este cambio no modifica las URLs de webhooks de BALTO.

Referencias: [certificados públicos para IP de Let's Encrypt](https://letsencrypt.org/2026/01/15/6day-and-ip-general-availability), [configuración TLS de Caddy](https://caddyserver.com/docs/caddyfile/directives/tls).
