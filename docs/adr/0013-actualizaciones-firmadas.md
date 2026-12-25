# 0013. Actualizaciones firmadas

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Fuera de WordPress.org no hay actualizaciones automáticas. Sin ellas, los fallos de seguridad se quedan en los sitios. Y como el plugin controla todo el sitio, una actualización alterada sería muy grave.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Mecanismo nativo de WordPress con versiones firmadas** | Se actualiza como cualquier plugin y rechaza archivos alterados | Hay que cuidar la clave de firma |
| B. Librería `plugin-update-checker` | Menos que programar | Consulta la API de GitHub, limitada a 60 peticiones por hora y por IP. En hosting compartido se agotan |
| C. Subir el zip a mano | Nada que construir | La mayoría no actualiza |

## Decisión

Opción A.

1. La cabecera `Update URI` indica a WordPress de dónde vienen las actualizaciones.
2. Cada versión publica un archivo pequeño con número, requisitos, huella del zip y firma. El plugin lo lee como descarga normal, sin usar la API de GitHub, y guarda la respuesta unas horas.
3. Antes de instalar, el plugin comprueba la firma con la clave pública que ya lleva dentro. Si no coincide, no instala y avisa.
4. La firma cubre también el número de versión, para que nadie pueda ofrecer una versión vieja como si fuera nueva.

La clave privada se genera y se guarda fuera de GitHub, en el equipo del responsable del proyecto. Se firma ahí, no en el servidor de pruebas. Así, quien entre al repositorio no puede publicar una versión válida.

## Consecuencias

- El plugin lleva dos claves públicas: la principal y una de reserva. Si se pierde o se filtra la principal, la siguiente versión se firma con la otra.
- La primera instalación no pasa por esta comprobación. La página de descarga publica la huella del archivo.
- Antes de la 1.0 se prueba que la descarga directa aguanta muchas consultas desde una misma IP.

## Fuentes

- [Cabecera `Update URI`](https://make.wordpress.org/core/2021/06/29/introducing-update-uri-plugin-header-in-wordpress-5-8/)
- [Límites de la API de GitHub](https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api)
