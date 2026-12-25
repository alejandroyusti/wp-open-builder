# 0014. Pruebas

**Estado:** aceptada, 25 de diciembre de 2026

## Contexto

Hay que probar con varias versiones de WordPress y PHP, con una base de datos real y con Claude y ChatGPT de verdad. Las dos IA necesitan un sitio en internet con HTTPS.

## Opciones

| Opción | A favor | En contra |
|---|---|---|
| **A. Docker en local y un sitio de prueba en internet** | Base de datos real, varias versiones y conexión real con la IA | Hace falta un subdominio vacío en un hosting |
| B. Docker y un túnel temporal | Sin hosting | Expone el equipo y la dirección puede cambiar |
| C. Solo WordPress en el navegador | Nada que instalar | No usa MySQL y no sirve para probar ChatGPT |

## Decisión

Opción A, con `wp-env` en local y GitHub Actions en cada cambio.

| Qué se prueba | Cómo |
|---|---|
| Datos y operaciones | Pruebas de PHP. Ida y vuelta del formato, migraciones con ejemplos fijos de cada versión |
| Editor | Pruebas en un navegador real: insertar, editar, deshacer, guardar, conflicto |
| Aspecto | Comparación de capturas de cada elemento en móvil, tablet y escritorio |
| Accesibilidad y peso | Revisión automática por elemento y límite de tamaño por página |
| Escudos | Batería de ataques: órdenes escondidas, tokens de otro sitio, saltarse aprobaciones, redes privadas |
| Conexión con la IA | A mano, en el sitio de prueba, antes de cerrar cada fase que la toque |

## Consecuencias

- El sitio de prueba no lleva contenido real ni datos de personas, y no aparece en buscadores.
- WordPress en el navegador se usará como demostración pública, no como entorno de pruebas.
- Cada error corregido deja una prueba que lo cubre.

## Fuentes

- [`wp-env`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/)
- [Base de datos en WordPress Playground](https://developer.wordpress.org/playground/developers/architecture/wordpress-database/)
